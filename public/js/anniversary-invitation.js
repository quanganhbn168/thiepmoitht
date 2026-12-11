/*
 * Thiệp kỷ niệm 15 năm - hiệu ứng.
 * Mọi hiệu ứng chỉ là lớp phủ: thiếu GSAP (CDN lỗi) hoặc máy bật "giảm chuyển động"
 * thì nội dung vẫn hiện đủ, nút "Mở thiệp mời" vẫn mở được.
 */
(function () {
    'use strict';

    var root = document.documentElement;
    var gsap = window.gsap;
    var ScrollTrigger = window.ScrollTrigger;
    var reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var animate = Boolean(gsap) && !reduceMotion;

    if (animate && ScrollTrigger) {
        gsap.registerPlugin(ScrollTrigger);
    }

    setupCountdown();
    setupRsvpForm();
    setupMap();

    var intro = document.getElementById('intro');
    var hasIntro = root.classList.contains('has-intro') && intro;

    if (animate) {
        setupScrollEffects();
    }

    if (hasIntro) {
        window.scrollTo(0, 0);
        setupIntro();
    } else {
        heroEnter();
        focusRsvpIfNeeded();
    }

    // ---------------------------------------------------------------- Màn mở thiệp
    function setupIntro() {
        var introEmblem = document.getElementById('introEmblem');
        var heroEmblem = document.getElementById('heroEmblem');
        var openButton = document.getElementById('openInvite');
        var yearCounter = intro.querySelector('[data-year-counter]');
        var introTimeline = null;
        var bob = null;

        root.classList.add('intro-ready');

        if (animate) {
            gsap.set(heroItems(), { autoAlpha: 0, y: 28 });

            introTimeline = gsap.timeline({ defaults: { ease: 'power3.out' } });
            introTimeline
                .from('.intro__logo', { autoAlpha: 0, y: -24, duration: 0.8 })
                // Inset âm để nét bay của chữ viết tay không bị cắt; xong thì gỡ hẳn clip-path.
                .fromTo('.intro__script',
                    { clipPath: 'inset(-40% 100% -40% -20%)' },
                    { clipPath: 'inset(-40% -20% -40% -20%)', duration: 1.2, ease: 'power2.inOut', clearProps: 'clipPath' },
                    '-=0.35')
                .from(introEmblem, { autoAlpha: 0, scale: 0.35, rotation: -8, duration: 1.5, ease: 'elastic.out(1, 0.6)' }, '-=0.9')
                .from('.intro__years', { autoAlpha: 0, y: 16, duration: 0.6 }, '-=0.9')
                .add(countYears(yearCounter), '<')
                .from('.intro__guest, .intro__open', { autoAlpha: 0, y: 18, duration: 0.7, stagger: 0.15 }, '-=1');

            bob = gsap.to(introEmblem, {
                y: -12, duration: 2.2, ease: 'sine.inOut', yoyo: true, repeat: -1, delay: introTimeline.duration(),
            });
        }

        openButton.addEventListener('click', function () {
            openButton.disabled = true;

            if (!animate) {
                finishIntro();
                return;
            }

            if (introTimeline) {
                introTimeline.progress(1);
            }
            if (bob) {
                bob.kill();
            }

            // FLIP: đo vị trí khối 15 ở màn mở và ở hero, rồi cho nó bay lên đúng chỗ.
            var from = introEmblem.getBoundingClientRect();
            var to = heroEmblem.getBoundingClientRect();
            var currentY = Number(gsap.getProperty(introEmblem, 'y')) || 0;
            var currentScale = Number(gsap.getProperty(introEmblem, 'scale')) || 1;
            var dx = (to.left + to.width / 2) - (from.left + from.width / 2);
            var dy = (to.top + to.height / 2) - (from.top + from.height / 2);
            var targetScale = currentScale * (to.width / from.width);

            var openTimeline = gsap.timeline({ onComplete: finishIntro });
            openTimeline
                .to('.intro__fade', { autoAlpha: 0, y: -14, duration: 0.45, stagger: 0.04, ease: 'power2.in' })
                .to(introEmblem, { scale: currentScale * 1.1, duration: 0.4, ease: 'back.out(3)' }, 0)
                .to(introEmblem, { x: dx, y: currentY + dy, scale: targetScale, rotation: 0, duration: 1.2, ease: 'power3.inOut' }, 0.35)
                .to('.intro__panel', { yPercent: -100, duration: 1.1, ease: 'power3.inOut' }, 0.55)
                .add(heroEnter, 0.95);
        });
    }

    function finishIntro() {
        root.classList.remove('has-intro');
        if (intro && intro.parentNode) {
            intro.parentNode.removeChild(intro);
        }

        if (animate) {
            gsap.to('#heroEmblem', { y: -10, duration: 2.4, ease: 'sine.inOut', yoyo: true, repeat: -1 });
            if (ScrollTrigger) {
                ScrollTrigger.refresh();
            }
        }
    }

    function countYears(element) {
        if (!element) {
            return gsap.timeline();
        }

        var start = Number(element.getAttribute('data-from'));
        var end = Number(element.getAttribute('data-to'));
        var state = { value: start };
        element.textContent = String(start);

        return gsap.to(state, {
            value: end,
            duration: 2,
            ease: 'power2.out',
            onUpdate: function () {
                element.textContent = String(Math.round(state.value));
            },
        });
    }

    // ---------------------------------------------------------------- Hero
    function heroItems() {
        return document.querySelectorAll('[data-hero-item]');
    }

    function heroEnter() {
        if (!animate) {
            return;
        }

        gsap.fromTo(heroItems(), { autoAlpha: 0, y: 28 }, {
            autoAlpha: 1, y: 0, duration: 0.9, stagger: 0.1, ease: 'power3.out', overwrite: true,
        });

        if (!hasIntro) {
            gsap.from('#heroEmblem', { autoAlpha: 0, scale: 0.6, duration: 1.4, ease: 'elastic.out(1, 0.6)' });
            gsap.to('#heroEmblem', { y: -10, duration: 2.4, ease: 'sine.inOut', yoyo: true, repeat: -1, delay: 1.4 });
        }
    }

    // ---------------------------------------------------------------- Hiệu ứng cuộn
    function setupScrollEffects() {
        if (!ScrollTrigger) {
            return;
        }

        gsap.to('.hero__bg', {
            yPercent: 10, ease: 'none',
            scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: true },
        });

        gsap.to('[data-hero-emblem]', {
            y: -60, scale: 0.88, ease: 'none',
            scrollTrigger: { trigger: '.hero', start: 'top top', end: 'bottom top', scrub: true },
        });

        // Bánh răng chìm xoay theo cuộn, ảnh công trình chìm trôi chậm hơn nội dung.
        gsap.utils.toArray('[data-gear]').forEach(function (gear) {
            gsap.to(gear, {
                rotation: gear.hasAttribute('data-gear-reverse') ? -180 : 180, ease: 'none', transformOrigin: '50% 50%',
                scrollTrigger: { trigger: gear.parentElement, start: 'top bottom', end: 'bottom top', scrub: 0.8 },
            });
        });
        gsap.utils.toArray('[data-parallax]').forEach(function (layer) {
            gsap.fromTo(layer, { yPercent: -8 }, {
                yPercent: 8, ease: 'none',
                scrollTrigger: { trigger: layer.parentElement, start: 'top bottom', end: 'bottom top', scrub: true },
            });
        });

        var reveals = gsap.utils.toArray('.reveal');
        gsap.set(reveals, { autoAlpha: 0, y: 46 });
        ScrollTrigger.batch(reveals, {
            start: 'top 90%',
            once: true,
            onEnter: function (batch) {
                gsap.to(batch, { autoAlpha: 1, y: 0, duration: 0.9, stagger: 0.12, ease: 'power3.out', overwrite: true });
            },
        });

        var datebar = document.querySelector('.datebar');
        if (datebar) {
            gsap.from(datebar.querySelectorAll('.datebar__item'), {
                autoAlpha: 0, y: 24, scale: 0.85, duration: 0.8, stagger: 0.12, ease: 'back.out(2)',
                scrollTrigger: { trigger: datebar, start: 'top 85%', once: true },
            });
            gsap.from(datebar.querySelectorAll('.datebar__sep'), {
                scaleY: 0, duration: 0.8, ease: 'power2.out',
                scrollTrigger: { trigger: datebar, start: 'top 85%', once: true },
            });
        }

        var timeline = document.querySelector('[data-timeline]');
        if (timeline) {
            gsap.fromTo(timeline.querySelector('.tl__progress'), { scaleY: 0 }, {
                scaleY: 1, ease: 'none',
                scrollTrigger: { trigger: timeline, start: 'top 70%', end: 'bottom 55%', scrub: 0.6 },
            });

            gsap.utils.toArray(timeline.querySelectorAll('.tl__item')).forEach(function (item) {
                gsap.from(item, {
                    autoAlpha: 0, x: 24, duration: 0.7, ease: 'power3.out',
                    scrollTrigger: { trigger: item, start: 'top 88%', once: true },
                });
                ScrollTrigger.create({
                    trigger: item,
                    start: 'top 62%',
                    onEnter: function () { item.classList.add('is-on'); },
                    onLeaveBack: function () { item.classList.remove('is-on'); },
                });
            });
        }

        if (document.fonts && document.fonts.ready) {
            document.fonts.ready.then(function () { ScrollTrigger.refresh(); });
        }
        window.addEventListener('load', function () { ScrollTrigger.refresh(); });
    }

    // ---------------------------------------------------------------- Đếm ngược
    function setupCountdown() {
        var box = document.querySelector('[data-countdown]');
        if (!box) {
            return;
        }

        var target = new Date(box.getAttribute('data-countdown')).getTime();
        if (isNaN(target)) {
            return;
        }

        var cells = {
            days: box.querySelector('[data-unit="days"]'),
            hours: box.querySelector('[data-unit="hours"]'),
            minutes: box.querySelector('[data-unit="minutes"]'),
            seconds: box.querySelector('[data-unit="seconds"]'),
        };
        var timer = null;

        function write(cell, value) {
            var text = value < 10 ? '0' + value : String(value);
            if (!cell || cell.textContent === text) {
                return;
            }
            cell.textContent = text;
            if (animate) {
                gsap.fromTo(cell, { yPercent: -45, autoAlpha: 0 }, { yPercent: 0, autoAlpha: 1, duration: 0.35, ease: 'power2.out' });
            }
        }

        function tick() {
            var diff = target - Date.now();
            if (diff <= 0) {
                box.classList.add('is-live');
                if (timer) {
                    clearInterval(timer);
                }
                return;
            }

            var seconds = Math.floor(diff / 1000);
            write(cells.days, Math.floor(seconds / 86400));
            write(cells.hours, Math.floor((seconds % 86400) / 3600));
            write(cells.minutes, Math.floor((seconds % 3600) / 60));
            write(cells.seconds, seconds % 60);
        }

        tick();
        timer = setInterval(tick, 1000);
    }

    // ---------------------------------------------------------------- Bản đồ: bấm mới tải
    function setupMap() {
        var map = document.querySelector('[data-map-src]');
        var trigger = map ? map.querySelector('[data-map-load]') : null;
        if (!trigger) {
            return;
        }

        trigger.addEventListener('click', function (event) {
            event.preventDefault();
            var frame = document.createElement('iframe');
            frame.src = map.getAttribute('data-map-src');
            frame.title = map.getAttribute('data-map-title') || 'Bản đồ';
            frame.loading = 'lazy';
            frame.referrerPolicy = 'no-referrer-when-downgrade';
            map.replaceChild(frame, trigger);
        });
    }

    // ---------------------------------------------------------------- Form xác nhận
    function setupRsvpForm() {
        var form = document.querySelector('[data-rsvp-form]');
        if (!form) {
            return;
        }

        var countField = form.querySelector('[data-guest-count]');
        var radios = form.querySelectorAll('input[name="rsvp_status"]');

        Array.prototype.forEach.call(radios, function (radio) {
            radio.addEventListener('change', function () {
                if (countField) {
                    countField.hidden = radio.value === 'declined' && radio.checked;
                }
            });
        });

        form.addEventListener('submit', function () {
            var button = form.querySelector('button[type="submit"]');
            if (button) {
                button.disabled = true;
                button.textContent = 'Đang gửi...';
            }
        });
    }

    function focusRsvpIfNeeded() {
        if (root.getAttribute('data-focus') !== 'rsvp') {
            return;
        }
        var section = document.getElementById('xac-nhan');
        if (section) {
            if (animate) {
                gsap.set(section, { autoAlpha: 1, y: 0 });
            }
            section.scrollIntoView({ block: 'start' });
        }
    }
})();
