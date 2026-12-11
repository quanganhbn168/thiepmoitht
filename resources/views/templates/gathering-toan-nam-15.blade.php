{{-- Template Name: Kỷ niệm 15 năm - Toàn Nam --}}
{{-- Type: gathering --}}
@php
    $content = is_array($gathering->content) ? $gathering->content : [];
    $eventAt = $event->event_datetime;
    $yearEnd = $eventAt?->year ?? 2027;
    $yearStart = $yearEnd - 15;

    $inviteeName = $guest ? trim((string) ($guest->greeting ?: $guest->name)) : '';
    $defaultAudience = 'Quý Đối tác • Quý Khách hàng • Quý Thân hữu';
    $hostName = $gathering->host_name ?: 'Công ty Cổ phần Cơ khí Xây dựng Toàn Nam';
    $headline = trim((string) data_get($content, 'invitation_headline')) ?: 'Khát vọng - Đổi mới - Vươn xa';
    $closing = trim((string) $event->host_note) ?: 'Sự hiện diện của Quý Anh/Chị là niềm vinh hạnh đối với Toàn Nam';
    $rsvpNote = trim((string) $event->menu_note);
    $dressCode = trim((string) $event->dress_code);
    $introduction = trim(strip_tags((string) data_get($content, 'introduction'))) !== ''
        ? data_get($content, 'introduction')
        : null;

    // Toàn bộ tài nguyên tự host: font, GSAP, ảnh. Chỉ bản đồ/lịch Google mở khi khách bấm.
    $img = fn (string $file): string => asset('images/anniversary/'.$file);
    $logoUrl = $img('toan-nam-logo.png');
    $emblemUrl = $img('15-nam-emblem.png');
    $heroBg = $gathering->getFirstMediaUrl('cover') ?: $img('hero-bg.jpg');
    $shareImage = $gathering->getFirstMediaUrl('share') ?: $img('thiep-cung.jpg');
    // QR: ảnh upload trong admin được ưu tiên; không có thì server tự tạo QR trỏ về link thiệp chung.
    $qrImage = $gathering->getFirstMediaUrl('invite_qr') ?: null;
    $qrSvg = $qrImage ? null : \App\Support\InvitationQr::inlineSvg($event->main_url);

    $weekday = $eventAt ? \Illuminate\Support\Str::ucfirst($eventAt->locale('vi')->translatedFormat('l')) : null;
    $venueLine = collect([$gathering->venue_name, $gathering->venue_address])->filter()->implode(', ');
    $mapUrl = $gathering->map_url ?: ($venueLine !== '' ? 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($venueLine) : null);
    $mapEmbedUrl = $venueLine !== '' ? 'https://maps.google.com/maps?q='.rawurlencode($venueLine).'&z=16&output=embed' : null;
    $calendarUrl = $eventAt
        ? 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => 'Lễ kỷ niệm 15 năm - '.$gathering->title,
            'dates' => $eventAt->copy()->utc()->format('Ymd\THis\Z').'/'.$eventAt->copy()->addHours(6)->utc()->format('Ymd\THis\Z'),
            'location' => $venueLine,
            'details' => 'Thư mời: '.$event->main_url,
        ])
        : null;
    $phoneDigits = preg_replace('/\D+/', '', (string) $gathering->contact_phone);

    $rsvpDone = (bool) session('gathering_rsvp_success');
    $hasErrors = isset($errors) && $errors->any();
    $skipIntro = $rsvpDone || $hasErrors;
    $rsvpAction = $guest
        ? route('gathering.rsvp.store', ['gathering' => $gathering->slug, 'guest' => $guest->code])
        : route('gathering.shared-rsvp.store', ['gathering' => $gathering->slug]);
    // Mặc định "Tôi sẽ tham dự"; khách đã phản hồi thì giữ đúng lựa chọn cũ.
    $currentStatus = old('rsvp_status', $guest && $guest->rsvp_status !== 'pending' ? $guest->rsvp_status : 'attending');
    $currentCount = (int) old('guest_count', $guest?->guest_count ?: 1);
    $thanksMessage = $guest?->rsvp_status === 'declined'
        ? 'Toàn Nam Group xin cảm ơn Quý vị đã phản hồi. Rất mong có dịp được gặp Quý vị trong thời gian tới.'
        : 'Cảm ơn Quý vị đã xác nhận! Toàn Nam Group rất hân hạnh được đón tiếp Quý vị'
            .($eventAt ? ' vào '.$eventAt->format('H:i').' ngày '.$eventAt->format('d.m.Y') : '')
            .($gathering->venue_name ? ' tại '.$gathering->venue_name : '').'.';

    // Bánh răng chìm (cùng hình ảnh với logo Toàn Nam), dựng bằng SVG để nhẹ và nét.
    $gearPoints = [];
    $teeth = 12;
    for ($i = 0; $i < $teeth; $i++) {
        $base = 2 * M_PI * $i / $teeth;
        $step = 2 * M_PI / $teeth;
        foreach ([[0.0, 80], [0.1, 98], [0.42, 98], [0.52, 80]] as [$offset, $radius]) {
            $angle = $base + $step * $offset;
            $gearPoints[] = round(100 + $radius * cos($angle), 2).' '.round(100 + $radius * sin($angle), 2);
        }
    }
    $gearPath = 'M'.implode(' L', $gearPoints).' Z M152 100 A52 52 0 1 0 48 100 A52 52 0 1 0 152 100 Z';
    $marquee = ['Toàn Nam Group', 'Kỷ niệm 15 năm thành lập', $yearStart.' – '.$yearEnd, $headline];
@endphp
<!doctype html>
<html lang="vi" class="{{ $skipIntro ? 'skip-intro' : '' }}" @if($rsvpDone || $hasErrors) data-focus="rsvp" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#0c3a91">
    <title>{{ $event->meta_title }}</title>
    <meta name="description" content="{{ $event->meta_description }}">
    <link rel="canonical" href="{{ $event->canonical_url }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $event->meta_title }}">
    <meta property="og:description" content="{{ $event->meta_description }}">
    <meta property="og:url" content="{{ $event->url }}">
    <meta property="og:image" content="{{ $shareImage }}">
    <link rel="icon" href="{{ $logoUrl }}">
    <link rel="preload" as="image" href="{{ $emblemUrl }}">
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/anniversary/great-vibes-normal-400-vietnamese.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/anniversary/montserrat-vietnamese.woff2') }}" crossorigin>
    <link rel="stylesheet" href="{{ asset('fonts/anniversary/fonts.css') }}">
    <script>
        document.documentElement.classList.add('js');
        if (!document.documentElement.classList.contains('skip-intro')) {
            document.documentElement.classList.add('has-intro');
            if ('scrollRestoration' in history) { history.scrollRestoration = 'manual'; }
            // Chốt an toàn: JS hiệu ứng không chạy được thì bỏ màn mở thiệp, không để khách bị kẹt.
            setTimeout(function () {
                var root = document.documentElement;
                if (!root.classList.contains('intro-ready')) { root.classList.remove('has-intro'); }
            }, 8000);
        }
    </script>
    <style>
        :root {
            --blue-900: #0a2a6b; --blue-800: #0c3a91; --blue-700: #0f4fbf; --blue-600: #1766d6; --blue-500: #2a83ea;
            --sky-200: #cfe5fb; --sky-100: #e7f2fd; --sky-50: #f4f9ff;
            --ink: #0f2550; --muted: #50668b; --line: #cddff3; --gold: #c9973a; --gold-light: #f2d48c;
            --script: "Great Vibes", cursive;
            --display: "Montserrat", "Be Vietnam Pro", sans-serif;
            --body: "Be Vietnam Pro", system-ui, sans-serif;
        }
        *, *::before, *::after { box-sizing: border-box; }
        html { -webkit-text-size-adjust: 100%; }
        body { margin: 0; font-family: var(--body); color: var(--ink); background: var(--sky-50); line-height: 1.6; overflow-x: hidden; }
        html.has-intro body { overflow: hidden; }
        img { max-width: 100%; }
        a { color: inherit; }
        .nowrap { white-space: nowrap; }
        .justify { text-align: justify; text-align-last: center; hyphens: none; }

        /* ===== Khối 15 năm (dùng chung cho màn mở thiệp và hero) ===== */
        .emblem { position: relative; width: 100%; aspect-ratio: 803 / 707; }
        .emblem img { display: block; width: 100%; height: 100%; filter: drop-shadow(0 22px 28px rgba(12, 58, 145, .32)); }
        .emblem__shine {
            position: absolute; inset: 0; pointer-events: none;
            -webkit-mask: url('{{ $emblemUrl }}') center / 100% 100% no-repeat; mask: url('{{ $emblemUrl }}') center / 100% 100% no-repeat;
            background: linear-gradient(110deg, transparent 38%, rgba(255, 255, 255, .9) 49%, rgba(255, 244, 214, .6) 52%, transparent 62%);
            background-size: 260% 100%; background-position: 160% 0; mix-blend-mode: screen;
            animation: shine 4.2s ease-in-out 1.2s infinite;
        }
        @keyframes shine { 0% { background-position: 160% 0; } 55%, 100% { background-position: -60% 0; } }

        /* ===== Màn mở thiệp ===== */
        .intro { display: none; position: fixed; inset: 0; z-index: 100; }
        html.has-intro .intro { display: block; }
        html.has-intro:not(.intro-ready) .intro__content { visibility: hidden; }
        .intro__panel { position: absolute; inset: 0; overflow: hidden; background: radial-gradient(120% 80% at 50% 38%, #ffffff 0%, #e9f4fe 42%, #bcdaf7 100%); }
        .intro__rays {
            position: absolute; left: 50%; top: 42%; width: 220vmax; height: 220vmax; translate: -50% -50%;
            background: repeating-conic-gradient(from 0deg, rgba(42, 131, 234, .07) 0 6deg, transparent 6deg 18deg);
            -webkit-mask: radial-gradient(circle, #000 0, transparent 55%); mask: radial-gradient(circle, #000 0, transparent 55%);
            animation: spin 60s linear infinite;
        }
        @keyframes spin { to { rotate: 360deg; } }
        .intro__content {
            position: relative; height: 100%; display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 6px; padding: max(24px, env(safe-area-inset-top)) 24px max(28px, env(safe-area-inset-bottom)); text-align: center;
        }
        .intro__logo { width: 96px; height: auto; margin-bottom: 4px; }
        /* padding rộng để nét bay của chữ viết tay không bị cắt */
        .intro__script { margin: 0; padding: .12em .3em .08em; font-family: var(--script); font-size: clamp(3rem, 13vw, 4.4rem); line-height: 1.15; color: var(--blue-700); }
        .intro__emblem { width: min(70vw, 360px, 40vh); margin: 2px 0; will-change: transform; }
        .intro__years { margin: 0; display: flex; align-items: center; gap: 12px; font-family: var(--display); font-weight: 800; font-size: 1.15rem; letter-spacing: .14em; color: var(--blue-800); }
        .intro__years i { width: 34px; height: 2px; background: linear-gradient(90deg, var(--gold), var(--gold-light)); border-radius: 2px; }
        .intro__guest { margin: 10px 0 0; display: grid; gap: 2px; }
        .intro__guest small { font-size: .78rem; letter-spacing: .2em; text-transform: uppercase; color: var(--muted); }
        .intro__guest strong { font-family: var(--display); font-size: clamp(1.05rem, 4.6vw, 1.35rem); font-weight: 800; color: var(--blue-800); }
        .intro__open {
            position: relative; margin-top: 18px; padding: 15px 34px; border: 0; border-radius: 999px; cursor: pointer;
            font: 700 .95rem/1 var(--display); letter-spacing: .12em; text-transform: uppercase; color: #fff;
            background: linear-gradient(135deg, var(--blue-500), var(--blue-800)); box-shadow: 0 14px 30px -10px rgba(12, 58, 145, .6);
        }
        .intro__open::before, .intro__open::after {
            content: ""; position: absolute; inset: 0; border-radius: inherit; border: 2px solid rgba(42, 131, 234, .55);
            animation: ring 2.4s ease-out infinite; pointer-events: none;
        }
        .intro__open::after { animation-delay: 1.2s; }
        @keyframes ring { from { opacity: 1; transform: scale(1); } to { opacity: 0; transform: scale(1.35, 1.7); } }
        .intro__open:focus-visible { outline: 3px solid var(--gold-light); outline-offset: 4px; }
        .spark { position: absolute; width: 10px; height: 10px; background: #fff; border-radius: 50%; box-shadow: 0 0 12px 4px rgba(255, 255, 255, .9), 0 0 24px 8px rgba(42, 131, 234, .35); animation: twinkle 3s ease-in-out infinite; }
        .spark:nth-child(2) { left: 14%; top: 22%; animation-delay: .4s; }
        .spark:nth-child(3) { left: 82%; top: 18%; width: 7px; height: 7px; animation-delay: 1.1s; }
        .spark:nth-child(4) { left: 76%; top: 64%; animation-delay: 1.8s; }
        .spark:nth-child(5) { left: 10%; top: 70%; width: 6px; height: 6px; animation-delay: 2.3s; }
        .spark:nth-child(6) { left: 52%; top: 9%; width: 6px; height: 6px; animation-delay: .9s; }
        @keyframes twinkle { 0%, 100% { opacity: .15; transform: scale(.6); } 50% { opacity: 1; transform: scale(1); } }

        /* ===== Topbar chạy chữ ===== */
        .topbar {
            position: absolute; z-index: 3; inset: 0 0 auto; overflow: hidden; white-space: nowrap; padding: 8px 0;
            font: 700 .7rem/1.4 var(--display); letter-spacing: .14em; text-transform: uppercase; color: #fff;
            background: linear-gradient(90deg, var(--blue-900), var(--blue-700), var(--blue-900));
        }
        .topbar__track { display: inline-flex; animation: marquee 36s linear infinite; }
        .topbar__group { display: inline-flex; align-items: center; }
        .topbar__group span { padding: 0 14px; }
        .topbar__group b { color: var(--gold-light); font-weight: 700; }
        @keyframes marquee { to { transform: translateX(-50%); } }

        /* ===== Hero ===== */
        .hero { position: relative; isolation: isolate; overflow: hidden; min-height: 100svh; display: flex; align-items: flex-start; padding: 64px 20px 110px; }
        .hero__bg { position: absolute; inset: -6% 0 0; z-index: -2; }
        .hero__bg img { width: 100%; height: 100%; object-fit: cover; object-position: 22% 100%; }
        .hero::after {
            content: ""; position: absolute; inset: 0; z-index: -1;
            background: linear-gradient(180deg, rgba(255, 255, 255, .9) 0%, rgba(244, 249, 255, .78) 40%, rgba(244, 249, 255, .55) 64%, rgba(244, 249, 255, .05) 82%, var(--sky-50) 100%);
        }
        .hero__inner { width: min(1120px, 100%); margin: 0 auto; display: grid; justify-items: center; text-align: center; gap: 4px; }
        .hero__logo { width: 104px; height: auto; }
        .hero__emblem { width: min(64vw, 300px); margin: 6px 0 0; }
        .hero__copy { display: grid; justify-items: center; }
        .script { font-family: var(--script); font-weight: 400; color: var(--blue-700); line-height: 1.15; padding: .1em .3em .05em; }
        .hero__script { margin: 0; font-size: clamp(3.1rem, 14vw, 5.6rem); }
        .hero__title { margin: 0; font-family: var(--display); font-weight: 900; text-transform: uppercase; line-height: 1.04; letter-spacing: .01em; }
        /* padding trên để dấu (Ễ, Ỷ...) không bị background-clip cắt mất */
        .hero__title span { display: block; padding: .2em .06em .02em; }
        .hero__title .l2 { margin-top: -.2em; }
        .gradient-text {
            background: linear-gradient(180deg, #3d8ff0 0%, var(--blue-700) 45%, var(--blue-900) 100%);
            -webkit-background-clip: text; background-clip: text; color: transparent;
            filter: drop-shadow(0 2px 0 #fff) drop-shadow(0 8px 14px rgba(12, 58, 145, .28));
        }
        .hero__title .l1 { font-size: clamp(1.9rem, 9vw, 3.6rem); }
        .hero__title .l2 { font-size: clamp(2.6rem, 13vw, 5.2rem); }
        .hero__company { margin: 14px 0 0; max-width: 30ch; font: 800 clamp(.82rem, 3.4vw, 1.12rem)/1.45 var(--display); text-transform: uppercase; color: var(--blue-800); letter-spacing: .02em; }
        .hero__slogan { margin: 12px 0 0; font: 800 clamp(.95rem, 4.2vw, 1.5rem)/1.3 var(--display); text-transform: uppercase; color: var(--blue-700); letter-spacing: .04em; }
        .hero__company, .hero__slogan { text-shadow: 0 0 2px #fff, 0 0 10px #fff, 0 0 18px rgba(255, 255, 255, .9); }
        .scroll-cue { position: absolute; left: 50%; bottom: 22px; translate: -50% 0; display: grid; justify-items: center; gap: 6px; font-size: .7rem; letter-spacing: .2em; text-transform: uppercase; color: #fff; text-decoration: none; text-shadow: 0 1px 6px rgba(10, 42, 107, .6); }
        .scroll-cue i { width: 22px; height: 34px; border: 2px solid currentColor; border-radius: 12px; position: relative; }
        .scroll-cue i::after { content: ""; position: absolute; left: 50%; top: 6px; width: 4px; height: 8px; margin-left: -2px; border-radius: 2px; background: currentColor; animation: wheel 1.8s ease-in-out infinite; }
        @keyframes wheel { 0% { opacity: 1; transform: translateY(0); } 70%, 100% { opacity: 0; transform: translateY(12px); } }
        html.has-intro .hero .emblem { opacity: 0; }

        /* ===== Nội dung: một nền liền, ảnh công trình + bánh răng + logo chìm ===== */
        .page {
            position: relative; isolation: isolate; overflow: clip;
            background: linear-gradient(180deg, var(--sky-50) 0%, #eaf3fd 22%, #f6faff 48%, #e8f1fc 74%, #f4f9ff 100%);
        }
        .deco { position: absolute; z-index: -1; pointer-events: none; }
        .deco-photo {
            left: 0; right: 0; height: 640px; background-size: cover; background-position: center;
            opacity: .16; mix-blend-mode: luminosity;
            -webkit-mask-image: linear-gradient(180deg, transparent 0%, #000 30%, #000 70%, transparent 100%);
            mask-image: linear-gradient(180deg, transparent 0%, #000 30%, #000 70%, transparent 100%);
        }
        .deco-gear { color: var(--blue-600); opacity: .07; }
        .deco-logo { left: 50%; width: min(90vw, 560px); translate: -50% 0; opacity: .06; filter: grayscale(.3); }
        .block { position: relative; padding: 56px 20px; }
        .block__inner { width: min(620px, 100%); margin: 0 auto; }
        .block + .block::before {
            content: ""; position: absolute; top: 0; left: 50%; width: min(220px, 50%); height: 1px; translate: -50% 0;
            background: linear-gradient(90deg, transparent, var(--gold), transparent);
        }
        .center { text-align: center; }
        .section-title { margin: 0 0 6px; text-align: center; font: 900 clamp(1.25rem, 5.6vw, 1.7rem)/1.25 var(--display); text-transform: uppercase; letter-spacing: .02em; color: var(--blue-800); }
        .section-sub { margin: 0 0 22px; text-align: center; font-size: .9rem; color: var(--muted); }
        .ornament { display: flex; align-items: center; justify-content: center; gap: 10px; margin: 0 auto 16px; color: var(--gold); }
        .ornament::before, .ornament::after { content: ""; width: 54px; height: 1px; background: linear-gradient(90deg, transparent, var(--gold)); }
        .ornament::after { transform: scaleX(-1); }
        .ornament svg { width: 14px; height: 14px; }

        .invite__script { margin: 0; font-size: clamp(2.7rem, 12vw, 3.6rem); }
        .invite__name { margin: 8px 0 0; font: 800 clamp(1.25rem, 5.8vw, 1.7rem)/1.3 var(--display); color: var(--blue-800); }
        .invite__org { margin: 4px 0 0; font-weight: 600; color: var(--muted); }
        .invite__audience { margin: 8px 0 0; font: 800 clamp(.82rem, 3.5vw, 1rem)/1.5 var(--display); letter-spacing: .04em; text-transform: uppercase; color: var(--blue-700); }
        .dots { margin: 22px auto; border-top: 2px dotted #b7cbe5; width: 92%; }
        .invite__lead { margin: 0; font-size: .86rem; font-weight: 600; letter-spacing: .1em; text-transform: uppercase; color: var(--ink); }
        .invite__title { margin: 8px 0 0; font: 800 clamp(1.1rem, 5vw, 1.45rem)/1.35 var(--display); text-transform: uppercase; color: var(--blue-700); }
        .invite__slogan { margin: 4px 0 0; font: 800 clamp(.98rem, 4.4vw, 1.25rem)/1.35 var(--display); text-transform: uppercase; color: var(--blue-700); }
        .datebar { display: grid; grid-template-columns: 1fr auto 1.3fr auto 1fr; align-items: center; margin: 24px 0 18px; }
        .datebar__sep { width: 2px; height: 58px; background: linear-gradient(180deg, transparent, var(--blue-600), transparent); }
        .datebar__item { font-family: var(--display); color: var(--blue-800); }
        .datebar__big { font-weight: 900; font-size: clamp(1.6rem, 7.6vw, 2.3rem); line-height: 1; }
        .datebar__day { display: block; font: 500 clamp(.82rem, 3.6vw, 1rem)/1.2 var(--body); color: var(--ink); margin-bottom: 2px; }
        .datebar__date { font-weight: 900; font-size: clamp(2.3rem, 11vw, 3.3rem); line-height: 1; color: var(--blue-700); }
        .venue { display: grid; justify-items: center; gap: 2px; }
        .venue__name { margin: 0; display: inline-flex; align-items: center; gap: 8px; font: 800 clamp(1rem, 4.6vw, 1.2rem)/1.35 var(--display); text-transform: uppercase; color: var(--blue-800); }
        .venue__name svg { flex: none; width: 20px; height: 20px; }
        .venue__addr { margin: 0; font-weight: 500; color: var(--ink); }
        .invite__intro { margin: 18px 0 0; color: var(--muted); font-size: .95rem; }
        .invite__intro p { margin: 0 0 8px; text-align: justify; text-align-last: center; }

        .countdown { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; max-width: 420px; margin: 0 auto; }
        .countdown__box { position: relative; padding: 14px 4px 10px; border-radius: 16px; text-align: center; color: #fff; overflow: hidden; background: linear-gradient(160deg, var(--blue-500), var(--blue-800)); box-shadow: 0 14px 26px -16px rgba(12, 58, 145, .8); }
        .countdown__box::before { content: ""; position: absolute; inset: 0 0 50%; background: rgba(255, 255, 255, .1); }
        .countdown__num { position: relative; display: block; font: 900 clamp(1.7rem, 8vw, 2.4rem)/1 var(--display); font-variant-numeric: tabular-nums; }
        .countdown__label { position: relative; display: block; margin-top: 6px; font-size: .7rem; font-weight: 600; letter-spacing: .14em; text-transform: uppercase; opacity: .85; }
        .countdown-live { display: none; margin: 0; text-align: center; font: 800 1.05rem/1.5 var(--display); color: var(--blue-700); }
        [data-countdown].is-live .countdown { display: none; }
        [data-countdown].is-live .countdown-live { display: block; }

        .place__name { margin: 0; text-align: center; font: 900 clamp(1.3rem, 6vw, 1.7rem)/1.3 var(--display); text-transform: uppercase; color: var(--blue-700); }
        .place__address { margin: 4px 0 0; text-align: center; color: var(--muted); }
        .place__time { margin: 14px 0 0; text-align: center; font: 700 1rem/1.4 var(--display); color: var(--blue-800); }
        .map {
            position: relative; margin: 20px 0 0; border-radius: 18px; overflow: hidden; aspect-ratio: 16 / 10; display: grid; place-items: center;
            border: 1px solid var(--line); background: linear-gradient(135deg, rgba(255, 255, 255, .85), rgba(231, 242, 253, .85));
            box-shadow: 0 20px 40px -30px rgba(12, 58, 145, .6);
        }
        .map::before {
            content: ""; position: absolute; inset: 0; opacity: .5;
            background-image: linear-gradient(rgba(23, 102, 214, .12) 1px, transparent 1px), linear-gradient(90deg, rgba(23, 102, 214, .12) 1px, transparent 1px);
            background-size: 28px 28px;
        }
        .map iframe { position: absolute; inset: 0; width: 100%; height: 100%; border: 0; }
        .map__load { position: relative; display: grid; justify-items: center; gap: 8px; padding: 16px; text-decoration: none; color: var(--blue-800); font: 700 .95rem/1.3 var(--display); }
        .map__load svg { width: 40px; height: 40px; color: var(--blue-600); filter: drop-shadow(0 8px 10px rgba(12, 58, 145, .3)); }
        .map__load small { font: 500 .8rem/1.3 var(--body); color: var(--muted); }
        .actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
        .btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 48px; padding: 12px 16px; border-radius: 14px; border: 1.5px solid var(--blue-700);
            font: 700 .9rem/1.2 var(--display); text-decoration: none; text-align: center; cursor: pointer; transition: transform .2s ease, box-shadow .2s ease;
        }
        .btn svg { width: 18px; height: 18px; flex: none; }
        .btn--primary { color: #fff; border-color: transparent; background: linear-gradient(135deg, var(--blue-500), var(--blue-800)); box-shadow: 0 14px 26px -16px rgba(12, 58, 145, .9); }
        .btn--ghost { color: var(--blue-700); background: rgba(255, 255, 255, .8); }
        .btn:hover { transform: translateY(-2px); }
        .btn:focus-visible { outline: 3px solid var(--gold-light); outline-offset: 3px; }
        .btn--block { width: 100%; min-height: 54px; font-size: 1rem; letter-spacing: .06em; text-transform: uppercase; }

        .tl { position: relative; margin: 8px 0 0; }
        .tl__list { list-style: none; margin: 0; padding: 0; }
        .tl__track, .tl__progress { position: absolute; left: 124px; top: 10px; bottom: 10px; width: 2px; border-radius: 2px; }
        .tl__track { background: var(--line); }
        .tl__progress { background: linear-gradient(180deg, var(--blue-500), var(--blue-800)); transform-origin: top; }
        .tl__item { position: relative; display: grid; grid-template-columns: 110px 1fr; gap: 32px; padding: 10px 0; align-items: start; }
        .tl__time { font: 800 .88rem/1.6 var(--display); color: var(--blue-600); text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .tl__dot { position: absolute; left: 118px; top: 16px; width: 14px; height: 14px; border-radius: 50%; background: #fff; border: 2px solid var(--sky-200); transition: border-color .3s ease, background .3s ease, box-shadow .3s ease; }
        .tl__item.is-on .tl__dot, html:not(.js) .tl__dot { border-color: var(--blue-600); background: var(--blue-600); box-shadow: 0 0 0 5px rgba(42, 131, 234, .18); }
        .tl__title { margin: 0; font-weight: 600; font-size: 1rem; line-height: 1.5; color: var(--ink); }
        .tl__desc { margin: 2px 0 0; font-size: .86rem; color: var(--muted); text-align: justify; }

        .dress { display: flex; align-items: center; justify-content: center; gap: 14px; }
        .dress svg { flex: none; width: 40px; height: 40px; color: var(--blue-700); }
        .dress__label { margin: 0; font: 800 .78rem/1.4 var(--display); letter-spacing: .1em; text-transform: uppercase; color: var(--blue-600); }
        .dress__value { margin: 2px 0 0; font-weight: 700; }

        .rsvp-note { margin: -6px 0 20px; font-size: .92rem; color: var(--muted); }
        .alert { margin: 0 0 18px; padding: 14px 16px; border-radius: 14px; font-size: .95rem; }
        .alert--ok { background: #e8f6ee; border: 1px solid #b9e2c8; color: #165c33; }
        .alert--err { background: #fdeceb; border: 1px solid #f4c3bf; color: #8a2119; }
        .alert ul { margin: 0; padding-left: 18px; }
        .form, .form .two { display: grid; gap: 14px; }
        .field { display: grid; gap: 6px; }
        .field > span, .choices legend { font-size: .86rem; font-weight: 600; color: var(--ink); }
        .field em, .choices em { color: #c0392b; font-style: normal; }
        .field input, .field select, .field textarea {
            width: 100%; min-height: 48px; padding: 12px 14px; border-radius: 12px; border: 1.5px solid var(--line); background: rgba(255, 255, 255, .92);
            font: 500 1rem/1.4 var(--body); color: var(--ink); transition: border-color .2s ease, box-shadow .2s ease, background .2s ease;
        }
        .field input[readonly] { background: var(--sky-100); font-weight: 700; color: var(--blue-800); cursor: default; }
        .field textarea { min-height: 96px; resize: vertical; }
        .field input:focus, .field select:focus, .field textarea:focus { outline: none; border-color: var(--blue-500); background: #fff; box-shadow: 0 0 0 4px rgba(42, 131, 234, .15); }
        .choices { margin: 0; padding: 0; border: 0; display: grid; gap: 8px; }
        .choices legend { margin-bottom: 6px; padding: 0; }
        .choice { display: flex; align-items: center; gap: 12px; min-height: 50px; padding: 10px 14px; border-radius: 12px; border: 1.5px solid var(--line); background: rgba(255, 255, 255, .92); cursor: pointer; font-weight: 600; transition: border-color .2s ease, background .2s ease; }
        .choice input { flex: none; width: 20px; height: 20px; margin: 0; accent-color: var(--blue-700); }
        .choice:has(input:checked) { border-color: var(--blue-600); background: #fff; box-shadow: 0 0 0 3px rgba(42, 131, 234, .12); }
        .field[hidden] { display: none; }

        .closing { margin: 0 0 26px; font-style: italic; color: var(--blue-800); font-size: 1.05rem; }
        .contact { display: flex; flex-wrap: wrap; gap: 20px; align-items: center; justify-content: center; text-align: center; }
        .contact__label { margin: 0; font: 800 .78rem/1.4 var(--display); letter-spacing: .1em; text-transform: uppercase; color: var(--blue-600); }
        .contact__name { margin: 4px 0 0; font: 800 1.1rem/1.4 var(--display); color: var(--ink); }
        .contact__phone { display: inline-flex; align-items: center; gap: 6px; margin-top: 6px; font: 800 1.2rem/1.3 var(--display); color: var(--blue-700); text-decoration: none; }
        .contact__phone svg { width: 18px; height: 18px; }
        .contact__web { margin: 8px 0 0; font-size: .9rem; color: var(--muted); }
        .qr { display: grid; justify-items: center; gap: 6px; }
        .qr img { width: 120px; height: 120px; object-fit: contain; padding: 8px; border-radius: 14px; border: 2px solid var(--blue-700); background: #fff; }
        .qr__code { width: 120px; height: 120px; padding: 8px; border-radius: 14px; border: 2px solid var(--blue-700); background: #fff; color: var(--blue-800); }
        .qr__code svg { display: block; width: 100%; height: 100%; }
        .qr__code path { fill: currentColor; }
        .qr small { font-size: .72rem; color: var(--muted); line-height: 1.3; }
        .footer { padding: 10px 20px 40px; text-align: center; font-size: .78rem; color: var(--muted); }
        .footer img { width: 64px; height: auto; display: block; margin: 0 auto 8px; opacity: .9; }

        @media (min-width: 560px) {
            .block { padding: 72px 32px; }
            .tl__item { grid-template-columns: 124px 1fr; }
            .tl__track, .tl__progress { left: 138px; }
            .tl__dot { left: 132px; }
            .form .two { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        }
        @media (min-width: 960px) {
            .hero { align-items: center; padding: 90px 40px 130px; }
            .hero__inner { grid-template-columns: 1.05fr .95fr; grid-template-areas: "logo emblem" "copy emblem"; grid-template-rows: auto 1fr; align-items: center; text-align: left; justify-items: start; column-gap: 30px; }
            .hero__logo { grid-area: logo; width: 120px; }
            .hero__copy { grid-area: copy; justify-items: start; align-self: start; }
            .hero__emblem { grid-area: emblem; width: min(42vw, 520px); justify-self: center; }
            .hero__company { max-width: 34ch; }
            .scroll-cue { color: var(--blue-800); text-shadow: 0 0 8px #fff; }
            .deco-photo { height: 760px; }
        }
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation-duration: .01ms !important; animation-iteration-count: 1 !important; transition-duration: .01ms !important; }
        }
    </style>
</head>
<body>
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <symbol id="gear" viewBox="0 0 200 200"><path fill="currentColor" fill-rule="evenodd" d="{{ $gearPath }}"/></symbol>
        <symbol id="star" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2l2.4 7.4H22l-6.2 4.5 2.4 7.4L12 16.8l-6.2 4.5 2.4-7.4L2 9.4h7.6z"/></symbol>
        <symbol id="pin" viewBox="0 0 24 24"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></symbol>
    </svg>

    {{-- Màn mở thiệp: khối 15 năm ở giữa, bấm mở thì bay lên vị trí của nó trong hero --}}
    <div class="intro" id="intro" role="dialog" aria-modal="true" aria-label="Thư mời Lễ kỷ niệm 15 năm">
        <div class="intro__panel" aria-hidden="true">
            <span class="intro__rays"></span>
            <span class="spark"></span><span class="spark"></span><span class="spark"></span><span class="spark"></span><span class="spark"></span>
        </div>
        <div class="intro__content">
            <img class="intro__logo intro__fade" src="{{ $logoUrl }}" alt="Toàn Nam - Giải pháp toàn diện" width="929" height="632">
            <p class="intro__script intro__fade">Thư mời</p>
            <div class="emblem intro__emblem" id="introEmblem">
                <img src="{{ $emblemUrl }}" alt="Kỷ niệm 15 năm" width="803" height="707">
                <span class="emblem__shine" aria-hidden="true"></span>
            </div>
            <p class="intro__years intro__fade"><span>{{ $yearStart }}</span><i></i><span data-year-counter data-from="{{ $yearStart }}" data-to="{{ $yearEnd }}">{{ $yearEnd }}</span></p>
            @if($inviteeName !== '')
                <p class="intro__guest intro__fade"><small>Kính gửi</small><strong>{{ $inviteeName }}</strong></p>
            @endif
            <button type="button" class="intro__open intro__fade" id="openInvite">Mở thiệp mời</button>
        </div>
    </div>

    <header class="hero" id="top">
        <div class="topbar" data-hero-item aria-label="Toàn Nam Group - Kỷ niệm 15 năm thành lập {{ $yearStart }} – {{ $yearEnd }}">
            <div class="topbar__track" aria-hidden="true">
                @for($copy = 0; $copy < 6; $copy++)
                    <span class="topbar__group">@foreach($marquee as $text)<span>{{ $text }}</span><b>★</b>@endforeach</span>
                @endfor
            </div>
        </div>
        <div class="hero__bg" aria-hidden="true"><img src="{{ $heroBg }}" alt="" fetchpriority="high"></div>
        <div class="hero__inner">
            <img class="hero__logo" src="{{ $logoUrl }}" alt="Toàn Nam - Giải pháp toàn diện" width="929" height="632" data-hero-item>
            <div class="hero__emblem" data-hero-emblem>
                <div class="emblem" id="heroEmblem">
                    <img src="{{ $emblemUrl }}" alt="" width="803" height="707">
                    <span class="emblem__shine" aria-hidden="true"></span>
                </div>
            </div>
            <div class="hero__copy">
                <p class="script hero__script" data-hero-item>Thư mời</p>
                <h1 class="hero__title gradient-text" data-hero-item>
                    <span class="l1">Lễ kỷ niệm</span>
                    <span class="l2">15 năm</span>
                </h1>
                <p class="hero__company" data-hero-item>{{ $hostName }}</p>
                <p class="hero__slogan" data-hero-item>{{ $headline }}</p>
            </div>
        </div>
        <a class="scroll-cue" href="#thu-moi" data-hero-item><i></i>Xem thư mời</a>
    </header>

    <main class="page">
        <section class="block" id="thu-moi">
            <svg class="deco deco-gear" data-gear style="top:-60px;right:-110px;width:320px;height:320px" aria-hidden="true"><use href="#gear"/></svg>
            <svg class="deco deco-gear" data-gear data-gear-reverse style="top:260px;left:-90px;width:200px;height:200px" aria-hidden="true"><use href="#gear"/></svg>
            <div class="block__inner center reveal">
                <p class="script invite__script">Trân trọng kính mời</p>
                @if($inviteeName !== '')
                    <p class="invite__name">{{ $inviteeName }}</p>
                    @if(filled($guest?->organization))<p class="invite__org">{{ $guest->organization }}</p>@endif
                @else
                    <p class="invite__audience">{!! collect(explode(' • ', $defaultAudience))->map(fn ($part) => '<span class="nowrap">'.e($part).'</span>')->implode(' • ') !!}</p>
                @endif
                <div class="dots" aria-hidden="true"></div>
                <p class="invite__lead">Tới tham dự chương trình</p>
                <h2 class="invite__title">{{ $gathering->title }}</h2>
                <p class="invite__slogan">{{ $headline }}</p>

                @if($eventAt)
                    <div class="datebar" aria-label="Thời gian: {{ $eventAt->format('H:i') }} {{ $weekday }} ngày {{ $eventAt->format('d.m.Y') }}">
                        <span class="datebar__item datebar__big">{{ $eventAt->format('H:i') }}</span>
                        <span class="datebar__sep" aria-hidden="true"></span>
                        <span class="datebar__item"><span class="datebar__day">{{ $weekday }} ngày</span><span class="datebar__date">{{ $eventAt->format('d.m') }}</span></span>
                        <span class="datebar__sep" aria-hidden="true"></span>
                        <span class="datebar__item datebar__big">{{ $eventAt->format('Y') }}</span>
                    </div>
                @endif

                @if($venueLine !== '')
                    <div class="venue">
                        @if($gathering->venue_name)<p class="venue__name"><svg aria-hidden="true"><use href="#pin"/></svg>{{ $gathering->venue_name }}</p>@endif
                        @if($gathering->venue_address)<p class="venue__addr">{{ $gathering->venue_address }}</p>@endif
                    </div>
                @endif

                @if($introduction)
                    <div class="invite__intro">{!! $introduction !!}</div>
                @endif
            </div>
        </section>

        @if($eventAt)
            <section class="block" data-countdown="{{ $eventAt->toIso8601String() }}" aria-labelledby="countdown-title">
                <div class="deco deco-photo" data-parallax style="top:-120px;background-image:url('{{ $img('bg-khung-thep.jpg') }}')" aria-hidden="true"></div>
                <div class="block__inner reveal">
                    <h2 class="section-title" id="countdown-title">Sự kiện sẽ diễn ra sau</h2>
                    <div class="ornament" aria-hidden="true"><svg><use href="#star"/></svg></div>
                    <div class="countdown">
                        <div class="countdown__box"><span class="countdown__num" data-unit="days">00</span><span class="countdown__label">Ngày</span></div>
                        <div class="countdown__box"><span class="countdown__num" data-unit="hours">00</span><span class="countdown__label">Giờ</span></div>
                        <div class="countdown__box"><span class="countdown__num" data-unit="minutes">00</span><span class="countdown__label">Phút</span></div>
                        <div class="countdown__box"><span class="countdown__num" data-unit="seconds">00</span><span class="countdown__label">Giây</span></div>
                    </div>
                    <p class="countdown-live">Sự kiện đang diễn ra - Chào mừng Quý vị đến với Toàn Nam Group!</p>
                </div>
            </section>
        @endif

        @if($venueLine !== '')
            <section class="block" aria-labelledby="place-title">
                <div class="block__inner reveal">
                    <h2 class="section-title" id="place-title">Thời gian &amp; địa điểm</h2>
                    <div class="ornament" aria-hidden="true"><svg><use href="#star"/></svg></div>
                    @if($gathering->venue_name)<p class="place__name">{{ $gathering->venue_name }}</p>@endif
                    @if($gathering->venue_address)<p class="place__address">{{ $gathering->venue_address }}</p>@endif
                    @if($eventAt)<p class="place__time">{{ $eventAt->format('H:i') }} · {{ $weekday }}, ngày {{ $eventAt->format('d.m.Y') }}</p>@endif
                    @if($mapEmbedUrl)
                        {{-- Bản đồ Google chỉ tải khi khách bấm, trang không gọi dịch vụ ngoài lúc mở. --}}
                        <div class="map" data-map-src="{{ $mapEmbedUrl }}" data-map-title="Bản đồ {{ $venueLine }}">
                            <a class="map__load" href="{{ $mapUrl }}" target="_blank" rel="noopener" data-map-load>
                                <svg aria-hidden="true"><use href="#pin"/></svg>
                                Xem bản đồ
                                <small>Chạm để mở bản đồ Google</small>
                            </a>
                        </div>
                    @endif
                    <div class="actions">
                        @if($mapUrl)
                            <a class="btn btn--primary" href="{{ $mapUrl }}" target="_blank" rel="noopener">
                                <svg aria-hidden="true"><use href="#pin"/></svg>
                                Chỉ đường
                            </a>
                        @endif
                        @if($calendarUrl)
                            <a class="btn btn--ghost" href="{{ $calendarUrl }}" target="_blank" rel="noopener">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg>
                                Lưu vào lịch
                            </a>
                        @endif
                    </div>
                </div>
            </section>
        @endif

        @if($event->schedule->isNotEmpty())
            <section class="block" aria-labelledby="timeline-title">
                <div class="deco deco-photo" data-parallax style="top:-80px;background-image:url('{{ $img('bg-han.jpg') }}')" aria-hidden="true"></div>
                <svg class="deco deco-gear" data-gear style="bottom:-40px;right:-80px;width:240px;height:240px" aria-hidden="true"><use href="#gear"/></svg>
                <div class="block__inner reveal">
                    <h2 class="section-title" id="timeline-title">Timeline chương trình</h2>
                    <p class="section-sub">{{ $headline }}</p>
                    <div class="tl" data-timeline>
                        <span class="tl__track" aria-hidden="true"></span>
                        <span class="tl__progress" aria-hidden="true"></span>
                        <ol class="tl__list">
                            @foreach($event->schedule as $item)
                                <li class="tl__item">
                                    <span class="tl__time">{{ $item->time }}</span>
                                    <span class="tl__dot" aria-hidden="true"></span>
                                    <div>
                                        <p class="tl__title">{{ $item->title }}</p>
                                        @if(filled($item->description))<p class="tl__desc">{{ $item->description }}</p>@endif
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </div>
            </section>
        @endif

        @if($dressCode !== '')
            <section class="block">
                <div class="block__inner dress reveal">
                    <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" aria-hidden="true"><path d="M17 6l7 8 7-8 9 5-4 10-5-2v23H17V19l-5 2-4-10z"/><path d="M24 14v28"/></svg>
                    <div>
                        <p class="dress__label">Trang phục (Dress code)</p>
                        <p class="dress__value">{{ $dressCode }}</p>
                    </div>
                </div>
            </section>
        @endif

        <section class="block" id="xac-nhan" aria-labelledby="rsvp-title">
            <div class="deco deco-photo" data-parallax style="top:0;background-image:url('{{ $img('bg-nha-xuong.jpg') }}')" aria-hidden="true"></div>
            <div class="block__inner reveal">
                <h2 class="section-title" id="rsvp-title">Xác nhận tham dự</h2>
                <div class="ornament" aria-hidden="true"><svg><use href="#star"/></svg></div>
                @if($rsvpNote !== '')<p class="rsvp-note justify">{{ $rsvpNote }}</p>@endif

                @if($rsvpDone && $guest)
                    <div class="alert alert--ok" role="status">{{ $thanksMessage }}</div>
                @endif

                @if($hasErrors)
                    <div class="alert alert--err" role="alert">
                        <ul>@foreach($errors->all() as $message)<li>{{ $message }}</li>@endforeach</ul>
                    </div>
                @endif

                <form class="form" method="POST" action="{{ $rsvpAction }}" data-rsvp-form>
                    @csrf
                    <div class="two">
                        <label class="field">
                            <span>Họ và tên khách mời <em>*</em></span>
                            @if($guest)
                                <input value="{{ $guest->name }}" readonly aria-readonly="true" data-guest-name>
                            @else
                                <input name="name" value="{{ old('name') }}" placeholder="Nhập họ và tên..." autocomplete="name" maxlength="255" required>
                            @endif
                        </label>
                        <label class="field">
                            <span>Đơn vị / Công ty</span>
                            <input name="organization" value="{{ old('organization', $guest?->organization) }}" placeholder="Nhập tên đơn vị..." autocomplete="organization" maxlength="255">
                        </label>
                    </div>
                    <fieldset class="choices">
                        <legend>Quý vị có thể tham dự không? <em>*</em></legend>
                        <label class="choice"><input type="radio" name="rsvp_status" value="attending" @checked($currentStatus === 'attending') required> Tôi sẽ tham dự</label>
                        <label class="choice"><input type="radio" name="rsvp_status" value="declined" @checked($currentStatus === 'declined')> Rất tiếc, tôi không thể tham dự</label>
                    </fieldset>
                    <label class="field" data-guest-count @if($currentStatus === 'declined') hidden @endif>
                        <span>Số người tham dự</span>
                        <select name="guest_count">
                            @foreach([1, 2, 3, 4, 5] as $count)
                                <option value="{{ $count }}" @selected($currentCount === $count)>{{ $count }} người</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="field">
                        <span>Lời chúc gửi tới Toàn Nam</span>
                        <textarea name="note" rows="3" maxlength="1000" placeholder="Gửi lời chúc mừng kỷ niệm 15 năm Toàn Nam Group...">{{ old('note', $guest?->note) }}</textarea>
                    </label>
                    <button type="submit" class="btn btn--primary btn--block">{{ $guest && $guest->rsvp_status !== 'pending' ? 'Cập nhật xác nhận' : 'Xác nhận tham dự' }}</button>
                </form>
            </div>
        </section>

        <section class="block">
            <img class="deco deco-logo" data-parallax src="{{ $logoUrl }}" alt="" style="top:10px" aria-hidden="true">
            <div class="block__inner center reveal">
                <p class="closing">{{ $closing }}</p>
                <div class="contact">
                    <div>
                        @if($gathering->contact_name)
                            <p class="contact__label">Trưởng Ban tổ chức</p>
                            <p class="contact__name">{{ $gathering->contact_name }}</p>
                        @endif
                        @if($phoneDigits !== '')
                            <a class="contact__phone" href="tel:{{ $phoneDigits }}">
                                <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M6.6 10.8a15.1 15.1 0 0 0 6.6 6.6l2.2-2.2a1 1 0 0 1 1-.25 11.4 11.4 0 0 0 3.6.57 1 1 0 0 1 1 1V20a1 1 0 0 1-1 1A17 17 0 0 1 3 4a1 1 0 0 1 1-1h3.5a1 1 0 0 1 1 1c0 1.25.2 2.46.57 3.6a1 1 0 0 1-.25 1z"/></svg>
                                {{ $gathering->contact_phone }}
                            </a>
                        @endif
                        <p class="contact__web">Website: <a href="https://cokhitoannam.com/" target="_blank" rel="noopener">cokhitoannam.com</a></p>
                    </div>
                    @if($qrImage)
                        <div class="qr">
                            <img src="{{ $qrImage }}" alt="Mã QR" width="120" height="120" loading="lazy">
                            <small>Quét mã QR</small>
                        </div>
                    @elseif($qrSvg)
                        <div class="qr">
                            <div class="qr__code" role="img" aria-label="Mã QR mở thư mời">{!! $qrSvg !!}</div>
                            <small>Quét QR để<br>xem thư mời</small>
                        </div>
                    @endif
                </div>
            </div>
        </section>

        <footer class="footer">
            <img src="{{ $logoUrl }}" alt="" width="929" height="632" loading="lazy">
            © {{ $yearEnd }} Toàn Nam Group · {{ $yearStart }} – {{ $yearEnd }}
        </footer>
    </main>

    <script src="{{ asset('vendor/gsap/gsap.min.js') }}" defer></script>
    <script src="{{ asset('vendor/gsap/ScrollTrigger.min.js') }}" defer></script>
    <script src="{{ asset('js/anniversary-invitation.js') }}?v=2" defer></script>
</body>
</html>
