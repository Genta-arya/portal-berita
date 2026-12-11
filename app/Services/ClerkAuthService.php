<?php

namespace App\Services;

use App\Models\Reader;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ClerkAuthService
{
    public function isConfigured(): bool
    {
        return filled(config('services.clerk.publishable_key'))
            && filled(config('services.clerk.secret_key'))
            && filled($this->frontendApiHost());
    }

    public function publishableKey(): ?string
    {
        $pk = trim((string) config('services.clerk.publishable_key', ''));

        return $pk !== '' ? $pk : null;
    }

    public function frontendApiHost(): ?string
    {
        $explicit = trim((string) config('services.clerk.frontend_api', ''));
        if ($explicit !== '') {
            return preg_replace('#^https?://#', '', rtrim($explicit, '/'));
        }

        $pk = $this->publishableKey();
        if (! $pk || ! preg_match('/^pk_(test|live)_(.+)$/', $pk, $m)) {
            return null;
        }

        $decoded = base64_decode(strtr($m[2], '-_', '+/'), true);
        if ($decoded === false) {
            return null;
        }

        $host = rtrim($decoded, "$\0\r\n ");

        return preg_match('/^[a-z0-9.-]+$/i', $host) ? $host : null;
    }

    public function sdkScriptUrl(): ?string
    {
        $host = $this->frontendApiHost();

        return $host ? "https://{$host}/npm/@clerk/clerk-js@6/dist/clerk.browser.js" : null;
    }

    public function uiScriptUrl(): ?string
    {
        $host = $this->frontendApiHost();

        return $host ? "https://{$host}/npm/@clerk/ui@1/dist/ui.browser.js" : null;
    }

    public function verifySessionToken(string $jwt): array
    {
        $host = $this->frontendApiHost();
        if (! $host) {
            throw new RuntimeException('Clerk frontend API host belum dikonfigurasi.');
        }

        $parts = explode('.', $jwt);
        if (count($parts) !== 3) {
            throw new RuntimeException('Format token Clerk tidak valid.');
        }

        [$headB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode($this->b64UrlDecode($headB64), true);
        $claims = json_decode($this->b64UrlDecode($payloadB64), true);
        $signature = $this->b64UrlDecode($sigB64);

        if (! is_array($header) || ! is_array($claims) || $signature === '') {
            throw new RuntimeException('Payload token Clerk tidak valid.');
        }

        if (($header['alg'] ?? null) !== 'RS256' || empty($header['kid'])) {
            throw new RuntimeException('Algoritma atau key ID token tidak didukung.');
        }

        $jwk = $this->findJwk($host, (string) $header['kid']);
        $pem = $this->rsaJwkToPem($jwk);

        $verified = openssl_verify("{$headB64}.{$payloadB64}", $signature, $pem, OPENSSL_ALGO_SHA256);
        if ($verified !== 1) {
            throw new RuntimeException('Signature token Clerk tidak sah.');
        }

        $now = time();
        $exp = (int) ($claims['exp'] ?? 0);
        $nbf = (int) ($claims['nbf'] ?? 0);
        $iss = rtrim((string) ($claims['iss'] ?? ''), '/');
        $sub = trim((string) ($claims['sub'] ?? ''));

        if ($sub === '') {
            throw new RuntimeException('Subject token tidak ditemukan.');
        }
        if ($exp <= ($now - 30)) {
            throw new RuntimeException('Sesi Clerk sudah kedaluwarsa.');
        }
        if ($nbf > ($now + 30)) {
            throw new RuntimeException('Token Clerk belum aktif.');
        }
        if ($iss !== "https://{$host}") {
            throw new RuntimeException('Issuer token Clerk tidak cocok.');
        }

        return $claims;
    }

    public function fetchClerkUserProfile(string $clerkUserId): array
    {
        $secret = trim((string) config('services.clerk.secret_key', ''));
        if ($secret === '') {
            throw new RuntimeException('CLERK_SECRET_KEY belum dikonfigurasi.');
        }

        $resp = Http::withToken($secret)
            ->acceptJson()
            ->timeout(8)
            ->get("https://api.clerk.com/v1/users/{$clerkUserId}");

        if (! $resp->successful()) {
            throw new RuntimeException('Gagal memverifikasi profil pengguna ke Clerk.');
        }

        return $resp->json() ?? [];
    }

    public function syncReaderFromToken(string $jwt): Reader
    {
        $claims = $this->verifySessionToken($jwt);
        $clerkId = (string) $claims['sub'];
        $profile = $this->fetchClerkUserProfile($clerkId);

        if (! empty($profile['banned']) || ! empty($profile['locked'])) {
            throw new RuntimeException('Akun ini sedang dibatasi.');
        }

        $email = $this->extractPrimaryEmail($profile);
        $fullName = trim(($profile['first_name'] ?? '').' '.($profile['last_name'] ?? ''));
        if ($fullName === '') {
            $fullName = trim((string) ($profile['username'] ?? ''));
        }
        if ($fullName === '' && $email) {
            $fullName = strstr($email, '@', true) ?: 'Pembaca';
        }
        if ($fullName === '') {
            $fullName = 'Pembaca';
        }

        $avatarUrl = $profile['image_url'] ?? $profile['profile_image_url'] ?? null;

        $reader = Reader::updateOrCreate(
            ['clerk_user_id' => $clerkId],
            [
                'name' => mb_substr($fullName, 0, 120),
                'email' => $email ? mb_substr($email, 0, 190) : null,
                'avatar_url' => is_string($avatarUrl) ? mb_substr($avatarUrl, 0, 500) : null,
                'last_login_at' => now(),
            ]
        );

        if ($reader->is_banned) {
            throw new RuntimeException('Akun pembaca ini sedang dinonaktifkan.');
        }

        return $reader;
    }

    private function extractPrimaryEmail(array $profile): ?string
    {
        $primaryId = $profile['primary_email_address_id'] ?? null;
        foreach ($profile['email_addresses'] ?? [] as $item) {
            if ($primaryId && ($item['id'] ?? null) === $primaryId && ! empty($item['email_address'])) {
                return (string) $item['email_address'];
            }
        }
        $first = $profile['email_addresses'][0]['email_address'] ?? null;

        return is_string($first) && $first !== '' ? $first : null;
    }

    private function findJwk(string $host, string $kid): array
    {
        $cacheKey = 'clerk:jwks:'.md5($host);
        $keys = Cache::remember($cacheKey, 3600, fn () => $this->downloadJwks($host));

        foreach ($keys as $jwk) {
            if (($jwk['kid'] ?? null) === $kid && ($jwk['kty'] ?? null) === 'RSA') {
                return $jwk;
            }
        }

        // Refresh once on key rotation
        Cache::forget($cacheKey);
        $keys = Cache::remember($cacheKey, 3600, fn () => $this->downloadJwks($host));
        foreach ($keys as $jwk) {
            if (($jwk['kid'] ?? null) === $kid && ($jwk['kty'] ?? null) === 'RSA') {
                return $jwk;
            }
        }

        throw new RuntimeException('Kunci publik Clerk (JWKS) tidak ditemukan.');
    }

    private function downloadJwks(string $host): array
    {
        $resp = Http::acceptJson()->timeout(8)->get("https://{$host}/.well-known/jwks.json");
        if (! $resp->successful()) {
            throw new RuntimeException('Gagal mengunduh JWKS dari Clerk.');
        }

        return $resp->json('keys') ?? [];
    }

    private function rsaJwkToPem(array $jwk): string
    {
        if (empty($jwk['n']) || empty($jwk['e'])) {
            throw new RuntimeException('Format JWK RSA tidak lengkap.');
        }

        $modulus = $this->b64UrlDecode((string) $jwk['n']);
        $exponent = $this->b64UrlDecode((string) $jwk['e']);

        $rsaPubKey = $this->derSequence(
            $this->derInteger($modulus).$this->derInteger($exponent)
        );
        // OID 1.2.840.113549.1.1.1 (rsaEncryption) + NULL
        $algId = "\x30\x0d\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01\x05\x00";
        $bitString = "\x03".$this->derLength(strlen($rsaPubKey) + 1)."\x00".$rsaPubKey;
        $spki = $this->derSequence($algId.$bitString);

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($spki), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    private function derSequence(string $data): string
    {
        return "\x30".$this->derLength(strlen($data)).$data;
    }

    private function derInteger(string $bytes): string
    {
        $bytes = ltrim($bytes, "\x00");
        if ($bytes === '') {
            $bytes = "\x00";
        }
        if (ord($bytes[0]) >= 0x80) {
            $bytes = "\x00".$bytes;
        }

        return "\x02".$this->derLength(strlen($bytes)).$bytes;
    }

    private function derLength(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $encoded = ltrim(pack('N', $len), "\x00");

        return chr(0x80 | strlen($encoded)).$encoded;
    }

    private function b64UrlDecode(string $input): string
    {
        $pad = strlen($input) % 4;
        if ($pad > 0) {
            $input .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($input, '-_', '+/'), true);

        return $decoded === false ? '' : $decoded;
    }
}
