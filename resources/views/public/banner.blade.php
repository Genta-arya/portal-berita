@php
    $banners = \Illuminate\Support\Facades\Cache::remember('site:banners_'.$slot, 300, function () use ($slot) {
        return \Illuminate\Support\Facades\DB::table('ad_banners')
            ->where('slot', $slot)
            ->where('active', true)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->orderBy('id')
            ->get();
    });
    $carouselId = 'kr-ad-carousel-'.preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $slot).'-'.uniqid();
@endphp
@if($slot === 'floating' && $banners->isNotEmpty())
    @php $banner = $banners->first(); @endphp
    <aside class="kr-ad-floating" id="krFloatingAd" aria-label="Iklan melayang">
        <button type="button" class="kr-ad-floating-close" id="krFloatingAdClose" aria-label="Tutup iklan">&times;</button>
        <a href="{{ $banner->url }}" target="_blank" rel="sponsored noopener noreferrer">
            <img src="/media/{{ $banner->media_id }}/1280" alt="{{ $banner->alt }}" loading="lazy">
        </a>
    </aside>
    <style>
        .kr-ad-floating {
            position: fixed; top: 16px; right: 16px;
            z-index: 950; width: calc(100% - 32px); max-width: 360px;
            background: #ffffff; border-radius: 10px; box-shadow: 0 10px 30px rgba(0,0,0,0.22);
            padding: 4px; border: 1px solid rgba(15, 23, 42, 0.12);
        }
        .kr-ad-floating.is-hidden { display: none; }
        .kr-ad-floating a { display: block; line-height: 0; }
        .kr-ad-floating img { width: 100%; height: auto; display: block; border-radius: 7px; }
        .kr-ad-floating-close {
            position: absolute; top: -10px; right: -10px;
            width: 26px; height: 26px; border-radius: 999px; border: 2px solid #fff;
            background: #111827; color: #fff; font-size: 16px; line-height: 1;
            display: flex; align-items: center; justify-content: center;
            cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,0.25); padding: 0;
        }
        .kr-ad-floating-close:hover { background: #dc2626; }
        .kr-docked-ad-slot {
            position: sticky; top: 0; z-index: 45;
            background: #f8fafc; border-bottom: 1px solid #e2e8f0;
            padding: 6px 12px;
        }
        .kr-docked-ad-slot .kr-ad-floating {
            position: static; transform: none; width: 100%; max-width: 728px;
            margin: 0 auto; box-shadow: none; padding: 0; border: 0; background: transparent;
        }
        .kr-docked-ad-slot .kr-ad-floating-close { display: none; }
    </style>
    <script>
    (function() {
        const box = document.getElementById('krFloatingAd');
        const closeBtn = document.getElementById('krFloatingAdClose');
        const dockSlot = document.getElementById('krDockedAdSlot');
        if (!box || !closeBtn) return;

        function dockAd() {
            if (dockSlot) {
                dockSlot.appendChild(box);
                dockSlot.hidden = false;
                box.classList.remove('is-hidden');
            } else {
                box.classList.add('is-hidden');
            }
        }

        try {
            if (sessionStorage.getItem('kr_floating_ad_closed') === '1') {
                dockAd();
                return;
            }
        } catch (e) {}

        closeBtn.addEventListener('click', function() {
            try { sessionStorage.setItem('kr_floating_ad_closed', '1'); } catch (e) {}
            dockAd();
        });
    })();
    </script>
@elseif($banners->count() === 1)
    @php $banner = $banners->first(); @endphp
    <aside class="ad"><span>Iklan</span><a href="{{ $banner->url }}" target="_blank" rel="sponsored noopener noreferrer"><img src="/media/{{ $banner->media_id }}/1280" alt="{{ $banner->alt }}" width="1280" height="320" loading="lazy"></a></aside>
@elseif($banners->count() > 1)
    <aside class="ad kr-ad-carousel{{ $slot === 'home_top' ? ' kr-ad-carousel--header' : '' }}" id="{{ $carouselId }}" data-count="{{ $banners->count() }}" aria-label="Iklan">
        @if($slot !== 'home_top')<span>Iklan</span>@endif
        <div class="kr-ad-viewport">
            <div class="kr-ad-track">
                @foreach($banners as $idx => $banner)
                    <div class="kr-ad-slide{{ $idx === 0 ? ' is-active' : '' }}">
                        <a href="{{ $banner->url }}" target="_blank" rel="sponsored noopener noreferrer">
                            <img src="/media/{{ $banner->media_id }}/1280" alt="{{ $banner->alt }}" loading="{{ $idx === 0 ? 'eager' : 'lazy' }}">
                        </a>
                    </div>
                @endforeach
            </div>
            <button type="button" class="kr-ad-nav kr-ad-prev" aria-label="Iklan sebelumnya">&#10094;</button>
            <button type="button" class="kr-ad-nav kr-ad-next" aria-label="Iklan berikutnya">&#10095;</button>
        </div>
        <div class="kr-ad-dots" role="tablist" aria-label="Navigasi iklan">
            @foreach($banners as $idx => $banner)
                <button type="button" class="kr-ad-dot{{ $idx === 0 ? ' is-active' : '' }}" data-index="{{ $idx }}" aria-label="Iklan {{ $idx + 1 }}"></button>
            @endforeach
        </div>
    </aside>
    @once
        <style>
            .kr-ad-carousel { position: relative; overflow: hidden; width: 100%; }
            .reader .kr-ad-carousel--header, .kr-ad-carousel--header { margin: 0 0 14px !important; padding: 0; }
            .kr-ad-viewport { position: relative; overflow: hidden; border-radius: 10px; background: #f3f4f6; width: 100%; }
            .kr-ad-carousel--header .kr-ad-viewport { border-radius: 0 0 10px 10px; }
            .kr-ad-track { display: flex; transition: transform 0.6s cubic-bezier(0.22, 1, 0.36, 1); will-change: transform; }
            .kr-ad-slide { min-width: 100%; flex: 0 0 100%; opacity: 0.72; transform: scale(0.985); transition: opacity 0.55s ease, transform 0.55s ease; }
            .kr-ad-slide.is-active { opacity: 1; transform: scale(1); }
            .kr-ad-slide a { display: block; line-height: 0; width: 100%; }
            .reader .kr-ad-carousel .kr-ad-slide img,
            .kr-ad-carousel .kr-ad-slide img { width: 100%; height: auto; aspect-ratio: auto; display: block; object-fit: cover; border-radius: 10px; }
            .kr-ad-carousel--header .kr-ad-slide img { border-radius: 0 0 10px 10px; }
            .kr-ad-nav {
                position: absolute; top: 50%; transform: translateY(-50%);
                width: 34px; height: 34px; border: 0; border-radius: 999px;
                background: rgba(17, 24, 39, 0.55); color: #fff; font-size: 14px;
                display: flex; align-items: center; justify-content: center;
                cursor: pointer; opacity: 0; transition: opacity 0.2s ease, background 0.2s ease;
                z-index: 2; backdrop-filter: blur(4px);
            }
            .kr-ad-viewport:hover .kr-ad-nav, .kr-ad-nav:focus-visible { opacity: 1; }
            .kr-ad-nav:hover { background: rgba(17, 24, 39, 0.85); }
            .kr-ad-prev { left: 10px; }
            .kr-ad-next { right: 10px; }
            .kr-ad-dots {
                display: flex; align-items: center; justify-content: center;
                gap: 6px; margin-top: 8px; min-height: 14px;
            }
            .kr-ad-dot {
                width: 7px; height: 7px; padding: 0; border: 0; border-radius: 999px;
                background: #cbd5e1; cursor: pointer;
                transition: width 0.28s ease, transform 0.28s ease, background-color 0.28s ease, opacity 0.28s ease;
            }
            .kr-ad-dot.is-active { width: 20px; background: #dc2626; }
            .kr-ad-dot.is-edge { transform: scale(0.65); opacity: 0.65; }
            .kr-ad-dot.is-hidden { display: none; }
            @media (max-width: 640px) {
                .kr-ad-nav { opacity: 0.85; width: 28px; height: 28px; font-size: 12px; }
            }
        </style>
    @endonce
    <script>
    (function() {
        const root = document.getElementById(@json($carouselId));
        if (!root) return;
        const track = root.querySelector('.kr-ad-track');
        const slides = Array.from(root.querySelectorAll('.kr-ad-slide'));
        const dots = Array.from(root.querySelectorAll('.kr-ad-dot'));
        const prevBtn = root.querySelector('.kr-ad-prev');
        const nextBtn = root.querySelector('.kr-ad-next');
        const total = slides.length;
        if (total <= 1) return;

        let index = 0;
        let timer = null;
        const maxVisibleDots = 5;

        function updateDots(activeIdx) {
            if (total <= maxVisibleDots) {
                dots.forEach((d, i) => {
                    d.classList.toggle('is-active', i === activeIdx);
                    d.classList.remove('is-edge', 'is-hidden');
                });
                return;
            }
            const half = Math.floor(maxVisibleDots / 2);
            let start = Math.max(0, activeIdx - half);
            let end = start + maxVisibleDots - 1;
            if (end >= total) {
                end = total - 1;
                start = Math.max(0, end - maxVisibleDots + 1);
            }
            dots.forEach((d, i) => {
                const visible = i >= start && i <= end;
                d.classList.toggle('is-hidden', !visible);
                d.classList.toggle('is-active', i === activeIdx);
                const isEdge = visible && ((i === start && start > 0) || (i === end && end < total - 1));
                d.classList.toggle('is-edge', isEdge);
            });
        }

        function goTo(nextIdx) {
            index = ((nextIdx % total) + total) % total;
            track.style.transform = 'translate3d(-' + (index * 100) + '%, 0, 0)';
            slides.forEach((s, i) => s.classList.toggle('is-active', i === index));
            updateDots(index);
        }

        function startAuto() {
            stopAuto();
            timer = setInterval(() => goTo(index + 1), 4500);
        }

        function stopAuto() {
            if (timer) {
                clearInterval(timer);
                timer = null;
            }
        }

        if (prevBtn) prevBtn.addEventListener('click', () => { goTo(index - 1); startAuto(); });
        if (nextBtn) nextBtn.addEventListener('click', () => { goTo(index + 1); startAuto(); });
        dots.forEach((d, i) => d.addEventListener('click', () => { goTo(i); startAuto(); }));

        root.addEventListener('mouseenter', stopAuto);
        root.addEventListener('mouseleave', startAuto);

        let touchStartX = 0;
        root.addEventListener('touchstart', e => {
            touchStartX = e.changedTouches[0].clientX;
            stopAuto();
        }, { passive: true });
        root.addEventListener('touchend', e => {
            const dx = e.changedTouches[0].clientX - touchStartX;
            if (Math.abs(dx) > 40) {
                goTo(dx < 0 ? index + 1 : index - 1);
            }
            startAuto();
        }, { passive: true });

        updateDots(0);
        startAuto();
    })();
    </script>
@endif
