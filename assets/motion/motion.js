/*!
 * scrolla core · motion v2
 * Webflow-achtige animaties op basis van CSS-klassen en een auto-modus (zie includes/modules/motion.php).
 * Vereist gsap en ScrollTrigger; SplitText optioneel.
 */
(function () {
	'use strict';

	var html = document.documentElement;
	var gsap = window.gsap;
	var ST = window.ScrollTrigger;
	var Split = window.SplitText;
	var cfg = window.scrollaMotion || {};

	if (!html.classList.contains('m-on')) {
		return;
	}
	if (!gsap || !ST) {
		html.classList.remove('m-on');
		return;
	}

	gsap.registerPlugin(ST);
	if (Split) {
		gsap.registerPlugin(Split);
	}
	ST.config({ ignoreMobileResize: true });

	var EASE = 'expo.out';
	var IO = 'expo.inOut';
	var auto = html.classList.contains('m-auto');
	var desktop = window.matchMedia('(min-width: 992px) and (hover: hover) and (pointer: fine)').matches;
	var small = window.matchMedia('(max-width: 767px)').matches;
	var entering = html.classList.contains('m-enter');
	var claimed = typeof WeakSet === 'function' ? new WeakSet() : { has: function () { return false; }, add: function () {} };
	var order = typeof Map === 'function' ? new Map() : null;
	var SKIP = '[data-elementor-type="popup"], .e-off-canvas, .m-none';
	var CONTENT = '[data-elementor-type="wp-page"], [data-elementor-type="wp-post"], [data-elementor-type="single-post"], [data-elementor-type="single-page"], [data-elementor-type="single"], [data-elementor-type="archive"], [data-elementor-type="error-404"], main';

	function all(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}
	function claim(el) {
		if (!el || claimed.has(el) || el.closest(SKIP)) {
			return false;
		}
		claimed.add(el);
		return true;
	}
	function esc(s) {
		return s.replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; });
	}

	/* ---------- hero ---------- */
	var hero = document.querySelector('.m-hero') || (function () {
		var doc = document.querySelector(CONTENT);
		var first = doc ? doc.querySelector('.e-con.e-parent') : null;
		if (!first) {
			return null;
		}
		var r = first.getBoundingClientRect();
		return r.top < window.innerHeight * 0.5 && r.height > window.innerHeight * 0.45 ? first : null;
	})();
	var INTRO = entering ? 0.55 : 0.1;

	/* Eerste scherm zonder eigen hero (m-hero): komt met CSS in beeld, zodat tekst en beeld niet op het script wachten (LCP). */
	var topSec = (function () {
		var doc = document.querySelector('[data-elementor-type^="wp-"],[data-elementor-type^="single"],[data-elementor-type="archive"],[data-elementor-type="search-results"],[data-elementor-type="error-404"]');
		var f = doc ? doc.firstElementChild : null;
		if (!f || !f.classList.contains('elementor-element') || f.classList.contains('m-hero') || f.querySelector('.m-hero')) {
			return null;
		}
		return f;
	})();
	var topSec2 = topSec ? topSec.nextElementSibling : null;
	function inTop(el, two) {
		return !!topSec && (topSec.contains(el) || (!!two && !!topSec2 && topSec2.contains(el)));
	}

	function inHero(el) {
		return hero && hero.contains(el);
	}

	/* Vertraging op volgorde binnen dezelfde container; in de hero na de intro. */
	function delayFor(el) {
		var base = inHero(el) ? INTRO + 0.2 : 0;
		if (!order) {
			return base;
		}
		var box = el.parentElement ? el.parentElement.closest('.e-con') : null;
		if (!box) {
			return base;
		}
		var n = order.get(box) || 0;
		order.set(box, n + 1);
		return base + Math.min(n * 0.12, 0.7);
	}

	function trigger(el, start) {
		return { trigger: el, start: start || 'top 88%', once: true };
	}

	function title(el) {
		if (el.matches('h1,h2,h3,h4,h5,h6,p,.elementor-heading-title')) {
			return el;
		}
		return el.querySelector('.elementor-heading-title') || el.querySelector('h1,h2,h3,h4,h5,h6,p') || el;
	}

	/* ---------- basis-presets ---------- */
	function up(el, opts) {
		opts = opts || {};
		if (inHero(el)) {
			gsap.from(el, { y: Math.min(opts.y || 14, 14), duration: 1.1, delay: opts.delay || 0, ease: EASE, clearProps: 'transform' });
			return;
		}
		gsap.fromTo(el, { autoAlpha: 0, y: opts.y || 48 }, {
			autoAlpha: 1, y: 0, duration: 1.2, delay: opts.delay || 0, ease: EASE, clearProps: 'transform',
			scrollTrigger: trigger(el)
		});
	}

	function lines(el, chars, delay) {
		var t = title(el);
		if (!Split) {
			up(el, { delay: delay });
			return;
		}
		var center = getComputedStyle(t).textAlign === 'center';
		Split.create(t, {
			type: chars ? 'lines,words,chars' : 'lines',
			mask: 'lines',
			aria: /^H[1-6]$/.test(t.tagName) ? 'auto' : 'none',
			linesClass: 'm-line',
			autoSplit: true,
			onSplit: function (s) {
				gsap.set([el, t], { autoAlpha: 1 });
				if (chars) {
					return gsap.from(s.chars, {
						yPercent: 120, rotate: 8, filter: 'blur(6px)', duration: 1.3, delay: delay || 0, ease: EASE,
						stagger: { each: 0.025 }, scrollTrigger: trigger(t)
					});
				}
				return gsap.from(s.lines, {
					yPercent: 120, rotate: center ? 0 : 3, transformOrigin: center ? '50% 100%' : '0% 100%',
					duration: 1.35, delay: delay || 0, ease: EASE, stagger: 0.11, scrollTrigger: trigger(t)
				});
			}
		});
	}

	function para(el, delay) {
		var ps = all('p, li', el).filter(function (p) { return p.textContent.trim().length > 60; });
		if (!Split || !ps.length || small || inHero(el)) {
			up(el, { delay: delay, y: 30 });
			return;
		}
		gsap.set(el, { autoAlpha: 1 });
		ps.forEach(function (p, i) {
			Split.create(p, {
				type: 'lines',
				aria: 'none',
				autoSplit: true,
				onSplit: function (s) {
					return gsap.from(s.lines, {
						autoAlpha: 0, y: 26, duration: 1.1, ease: EASE, stagger: 0.07, delay: (delay || 0) + i * 0.1,
						scrollTrigger: trigger(p, 'top 90%')
					});
				}
			});
		});
	}

	function scrub(el) {
		var t = title(el);
		if (!Split) {
			return;
		}
		gsap.set(el, { autoAlpha: 1 });
		var s = new Split(t, { type: 'words', aria: /^H[1-6]$/.test(t.tagName) ? 'auto' : 'none' });
		gsap.fromTo(s.words, { opacity: 0.14 }, {
			opacity: 1, ease: 'none', stagger: 0.1,
			scrollTrigger: { trigger: t, start: 'top 88%', end: 'center 58%', scrub: true }
		});
	}

	function kids(el) {
		var loop = all('.e-loop-item', el).filter(function (k) { return !k.classList.contains('swiper-slide'); });
		if (loop.length) {
			return loop;
		}
		var box = el.querySelector(':scope > .e-con-inner') || el;
		return Array.prototype.slice.call(box.children);
	}

	function stagger(items) {
		items = items.filter(claim);
		if (!items.length) {
			return;
		}
		var withImg = items.filter(function (i) { return i.querySelector('img'); });
		gsap.set(items, { autoAlpha: 0, y: 80 });
		if (withImg.length) {
			gsap.set(withImg, { clipPath: 'inset(100% 0% 0% 0%)' });
		}
		ST.batch(items, {
			start: 'top 92%',
			once: true,
			onEnter: function (batch) {
				gsap.to(batch, { autoAlpha: 1, y: 0, clipPath: 'inset(0% 0% 0% 0%)', duration: 1.4, ease: EASE, stagger: 0.12, overwrite: true, clearProps: 'transform,clipPath' });
				batch.forEach(function (b, i) {
					var im = b.querySelector('img');
					if (im) {
						gsap.fromTo(im, { scale: 1.35 }, { scale: 1, duration: 1.8, ease: EASE, delay: i * 0.12, clearProps: 'scale' });
					}
				});
			}
		});
	}

	function curtain(el, media) {
		gsap.set(el, { visibility: 'visible' });
		var tl = gsap.timeline({ scrollTrigger: trigger(el, 'top 85%') });
		tl.fromTo(el, { clipPath: 'inset(100% 0% 0% 0%)' }, { clipPath: 'inset(0% 0% 0% 0%)', duration: 1.5, ease: IO, clearProps: 'clipPath' });
		if (media) {
			tl.fromTo(media, { scale: 1.4 }, { scale: 1.12, duration: 2, ease: EASE }, 0);
		}
		return tl;
	}

	function clip(el) {
		var media = el.querySelector('img,video,iframe');
		gsap.set(el, { visibility: 'visible' });
		var tl = gsap.timeline({ scrollTrigger: trigger(el, 'top 85%') });
		tl.fromTo(el, { clipPath: 'inset(14% 10% 14% 10%)' }, { clipPath: 'inset(0% 0% 0% 0%)', duration: 1.6, ease: IO, clearProps: 'clipPath' });
		if (media) {
			tl.fromTo(media, { scale: 1.3 }, { scale: 1, duration: 1.9, ease: EASE, clearProps: 'scale' }, 0);
		}
	}

	function parallax(el, media, amount) {
		media = media || el.querySelector('img,video') || el;
		amount = amount || 8;
		gsap.fromTo(media, { yPercent: -amount }, {
			yPercent: amount, ease: 'none',
			scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: true }
		});
	}

	function zoom(el) {
		var media = el.querySelector('img,video') || el;
		gsap.fromTo(media, { scale: 1.25 }, { scale: 1, duration: 2.6, ease: 'power3.out', delay: INTRO - 0.1 });
	}

	function count(el) {
		var walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT);
		var nodes = [];
		var n;
		var re = /\d+(?:[.,]\d+)?/g;
		while ((n = walker.nextNode())) {
			if (/\d/.test(n.nodeValue)) {
				nodes.push(n);
			}
		}
		nodes.forEach(function (node) {
			var orig = node.nodeValue;
			var o = { p: 0 };
			var render = function () {
				node.nodeValue = orig.replace(re, function (m) {
					var sep = m.indexOf(',') > -1 ? ',' : '.';
					var dec = (m.split(/[.,]/)[1] || '').length;
					var v = (parseFloat(m.replace(',', '.')) * o.p).toFixed(dec);
					return dec ? v.replace('.', sep) : (m.charAt(0) === '0' ? v.padStart(m.length, '0') : v);
				});
			};
			render();
			gsap.to(o, { p: 1, duration: 2, ease: 'power2.out', onUpdate: render, onComplete: function () { node.nodeValue = orig; }, scrollTrigger: trigger(el) });
		});
	}

	function tilt(el) {
		var items = kids(el);
		gsap.fromTo(items, { autoAlpha: 0, y: 160, rotation: '+=16', scale: 0.9 }, {
			autoAlpha: 1, y: 0, rotation: '-=16', scale: 1, duration: 1.6, ease: EASE, stagger: 0.14,
			delay: inHero(el) ? INTRO + 0.3 : 0, scrollTrigger: trigger(el, 'top 85%')
		});
		items.forEach(function (it, i) {
			gsap.to(it, { y: (i % 2 ? -1 : 1) * 40, ease: 'none', scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: 1 } });
		});
	}

	/* Pixels: bouwen in willekeurige volgorde op en blijven op hun plek; af en toe licht er rustig één op. */
	var pixelPool = [];
	function pixels(el) {
		var items = all('i, .pixel:not(.empty)', el);
		if (!items.length) {
			items = kids(el);
		}
		gsap.set(el, { autoAlpha: 1 });
		gsap.fromTo(items, { autoAlpha: 0 }, {
			autoAlpha: 1, duration: 0.5, ease: 'steps(3)',
			stagger: { each: 0.07, from: 'random' }, delay: inHero(el) ? INTRO + 0.4 : 0,
			scrollTrigger: trigger(el, 'top 92%')
		});
		pixelPool = pixelPool.concat(items);
	}
	function pixelLife() {
		if (!pixelPool.length) {
			return;
		}
		setInterval(function () {
			if (document.hidden) { return; }
			var vis = pixelPool.filter(function (p) { var r = p.getBoundingClientRect(); return r.bottom > 0 && r.top < window.innerHeight; });
			if (!vis.length) { return; }
			var p = vis[Math.floor(Math.random() * vis.length)];
			gsap.fromTo(p, { opacity: 1 }, { opacity: 0.35, duration: 1.4, yoyo: true, repeat: 1, ease: 'sine.inOut' });
		}, 1600);
	}

	/* Foto's die met het scrollen groter worden en uit elkaar schuiven. */
	function fan(el) {
		var items = all('.elementor-widget-image', el).filter(function (w) { return w.querySelector('img') && !/\.svg/i.test(w.querySelector('img').src); });
		if (!items.length) {
			return;
		}
		var box = el.getBoundingClientRect();
		var cx = box.left + box.width / 2;
		var spread = desktop ? 1 : 0.4;
		items.forEach(function (it) {
			var r = it.getBoundingClientRect();
			var dx = (r.left + r.width / 2) - cx;
			var dir = Math.abs(dx) < 20 ? 0 : (dx > 0 ? 1 : -1);
			gsap.set(it, { visibility: 'visible' });
			gsap.fromTo(it, { x: -dx * 0.6, scale: 0.75 }, {
				x: dir * Math.min(window.innerWidth, 1600) * 0.15 * spread, y: dir ? -30 : 0, scale: dir ? 1.15 : 1.28, ease: 'none',
				scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: 0.8 }
			});
			gsap.from(it, { autoAlpha: 0, duration: 1, ease: 'power2.out', scrollTrigger: trigger(el, 'top 85%') });
		});
	}

	/* Logo: SVG inline zetten, letters bouwen op, springen bij hover en leven mee met scrollen. */
	function logo(el) {
		var shown = function () { el.classList.add('m-logo-go'); };
		var img = el.querySelector('img');
		var own = !img ? el.querySelector('svg') : null;
		if (own) {
			own.classList.add('m-logo-svg');
			own.style.overflow = 'visible';
			play(own);
			return;
		}
		if (!img || !/\.svg(\?|$)/i.test(img.currentSrc || img.src)) {
			shown();
			return;
		}
		fetch(img.currentSrc || img.src, { credentials: 'same-origin' }).then(function (r) { return r.text(); }).then(function (txt) {
			var doc = new DOMParser().parseFromString(txt, 'image/svg+xml');
			var svg = doc.querySelector('svg');
			if (!svg) { return; }
			svg = document.importNode(svg, true);
			svg.removeAttribute('width');
			svg.removeAttribute('height');
			svg.setAttribute('role', 'img');
			svg.setAttribute('aria-label', img.getAttribute('alt') || 'Logo');
			svg.setAttribute('class', (img.getAttribute('class') || '') + ' m-logo-svg');
			var iw = img.offsetWidth;
			svg.style.cssText = 'display:block;width:' + (iw ? iw + 'px' : '100%') + ';max-width:100%;height:auto;overflow:visible';
			img.replaceWith(svg);
			play(svg);
		}).catch(shown);
		function play(svg) {
			var parts = all('path, polygon, rect:not([fill="none"])', svg).filter(function (p) { return p.getAttribute('fill') !== 'none'; });
			if (!parts.length) { shown(); return; }
			gsap.set(parts, { transformOrigin: '50% 50%', transformBox: 'fill-box' });
			var inHeader = !!el.closest('.elementor-location-header');
			if (inHeader || inHero(el)) {
				gsap.from(parts, { y: 60, rotation: function (i) { return (i - 1) * 25; }, opacity: 0, duration: 1.3, ease: 'back.out(1.6)', stagger: 0.09, delay: INTRO });
			} else {
				gsap.from(parts, {
					x: function (i) { return (i - 1) * 140; }, y: function (i) { return (i % 2 ? -1 : 1) * 120; },
					rotation: function (i) { return (i - 1) * 35; }, opacity: 0, ease: 'power3.out', stagger: 0.05,
					scrollTrigger: { trigger: el, start: 'top 95%', end: 'center 50%', scrub: 1 }
				});
			}
			shown();
			if (desktop) {
				el.addEventListener('pointerenter', function () {
					gsap.to(parts, { yPercent: -14, rotation: function (i) { return (i % 2 ? 9 : -9); }, duration: 0.22, ease: 'power2.out', stagger: 0.05, yoyo: true, repeat: 1, overwrite: 'auto' });
				});
			}
			if (inHeader) {
				var sk = gsap.quickTo(parts, 'skewX', { duration: 0.5, ease: 'power3' });
				ST.create({ start: 0, end: 'max', onUpdate: function (s) {
					sk(gsap.utils.clamp(-14, 14, s.getVelocity() / -150));
				} });
			}
		}
	}

	function spin(el) {
		var t = el.querySelector('svg,img') || el;
		var tw = gsap.to(t, { rotation: 360, duration: 24, ease: 'none', repeat: -1 });
		ST.create({
			trigger: el, start: 'top bottom', end: 'bottom top',
			onUpdate: function (s) {
				var v = Math.min(Math.abs(s.getVelocity()) / 200, 10) * (s.direction || 1);
				gsap.to(tw, { timeScale: 1 + v, duration: 0.2, overwrite: true, onComplete: function () {
					gsap.to(tw, { timeScale: 1, duration: 1.4, overwrite: true });
				} });
			}
		});
	}

	function magnet(btn) {
		if (!desktop || claimed.has(btn)) {
			return;
		}
		claimed.add(btn);
		var xTo = gsap.quickTo(btn, 'x', { duration: 0.6, ease: 'power3.out' });
		var yTo = gsap.quickTo(btn, 'y', { duration: 0.6, ease: 'power3.out' });
		btn.addEventListener('pointermove', function (e) {
			var r = btn.getBoundingClientRect();
			xTo((e.clientX - r.left - r.width / 2) * 0.28);
			yTo((e.clientY - r.top - r.height / 2) * 0.4);
		});
		btn.addEventListener('pointerleave', function () {
			xTo(0);
			yTo(0);
		});
	}

	/* Marquee: loopt door, versnelt en draait om met de scrollrichting. */
	function marquee(el) {
		var track = el.querySelector('.elementor-loop-container') || el.querySelector('.m-mq') || el.firstElementChild;
		if (!track) {
			return;
		}
		var wrap = document.createElement('div');
		wrap.className = 'm-mq-track';
		track.parentNode.insertBefore(wrap, track);
		wrap.appendChild(track);
		track.style.flex = 'none';
		var copy = track.cloneNode(true);
		copy.setAttribute('aria-hidden', 'true');
		all('a,button', copy).forEach(function (a) { a.setAttribute('tabindex', '-1'); });
		wrap.appendChild(copy);
		el.classList.add('m-marquee');
		var speed = parseFloat(el.getAttribute('data-speed') || '40');
		var tw;
		function build() {
			var w = track.getBoundingClientRect().width;
			if (tw) {
				tw.kill();
			}
			gsap.set(wrap, { x: 0 });
			tw = gsap.to(wrap, { x: -w, duration: w / speed, ease: 'none', repeat: -1 });
		}
		build();
		window.addEventListener('load', build);
		ST.create({
			trigger: el, start: 'top bottom', end: 'bottom top',
			onToggle: function (s) { if (tw) { s.isActive ? tw.play() : tw.pause(); } },
			onUpdate: function (s) {
				if (!tw) {
					return;
				}
				var v = Math.min(Math.abs(s.getVelocity()) / 300, 6);
				var dir = s.direction === -1 ? -1 : 1;
				gsap.to(tw, { timeScale: dir * (1 + v), duration: 0.25, overwrite: true, onComplete: function () {
					gsap.to(tw, { timeScale: dir, duration: 1.2, overwrite: true });
				} });
			}
		});
	}

	/* Stappen: lijn tekent mee, stappen lichten na elkaar op. */
	function steps(el) {
		var items = kids(el);
		var line = document.createElement('i');
		line.className = 'm-steps-line';
		(el.querySelector(':scope > .e-con-inner') || el).appendChild(line);
		gsap.set(items, { autoAlpha: 1 });
		var tl = gsap.timeline({ scrollTrigger: { trigger: el, start: 'top 80%', end: 'bottom 55%', scrub: 0.8 } });
		tl.to(line, { scaleX: 1, ease: 'none', duration: 1 }, 0);
		items.forEach(function (it, i) {
			tl.fromTo(it, { opacity: 0.15, y: 50 }, { opacity: 1, y: 0, ease: 'power2.out', duration: 0.5 }, i * (0.6 / Math.max(items.length - 1, 1)));
		});
	}

	/* Afbeeldingen: gordijn bij binnenkomen, daarna parallax. */
	function image(w) {
		var im = w.querySelector('img');
		if (!im || /\.svg(\?|$)/i.test(im.currentSrc || im.src)) {
			return;
		}
		var r = w.getBoundingClientRect();
		var cs = getComputedStyle(w);
		if (r.width < 220 || r.height < 160 || cs.opacity === '0' || cs.position === 'absolute' || cs.position === 'fixed') {
			return;
		}
		w.classList.add('m-img');
		curtain(w, im);
		if (small) {
			return;
		}
		gsap.fromTo(im, { yPercent: -5 }, { yPercent: 5, ease: 'none', scrollTrigger: { trigger: w, start: 'top bottom', end: 'bottom top', scrub: true } });
	}

	/* Kaarten: 3D-tilt met beeld dat tegenbeweegt. */
	function tilt3d(card) {
		if (!desktop || card._mTilt) {
			return;
		}
		card._mTilt = 1;
		var im = card.querySelector('img');
		gsap.set(card, { transformPerspective: 1000 });
		var rx = gsap.quickTo(card, 'rotationX', { duration: 0.7, ease: 'power3' });
		var ry = gsap.quickTo(card, 'rotationY', { duration: 0.7, ease: 'power3' });
		var ix = im ? gsap.quickTo(im, 'xPercent', { duration: 0.9, ease: 'power3' }) : null;
		var iy = im ? gsap.quickTo(im, 'yPercent', { duration: 0.9, ease: 'power3' }) : null;
		card.addEventListener('pointerenter', function () {
			if (im) { gsap.to(im, { scale: 1.12, duration: 1.2, ease: EASE }); }
		});
		card.addEventListener('pointermove', function (e) {
			var r = card.getBoundingClientRect();
			var px = (e.clientX - r.left) / r.width - 0.5;
			var py = (e.clientY - r.top) / r.height - 0.5;
			rx(-py * 8);
			ry(px * 8);
			if (ix) { ix(-px * 5); iy(-py * 5); }
		});
		card.addEventListener('pointerleave', function () {
			rx(0); ry(0);
			if (ix) { ix(0); iy(0); gsap.to(im, { scale: 1, duration: 1.2, ease: EASE }); }
		});
	}

	/* Carrousels: zichtbare slides met clip-reveal. */
	function carousel(w) {
		if (!claim(w)) {
			return;
		}
		w.classList.add('m-cwait');
		ST.create({
			trigger: w, start: 'top 88%', once: true,
			onEnter: function () {
				var vis = all('.swiper-slide', w).filter(function (s) {
					var r = s.getBoundingClientRect();
					return r.right > 0 && r.left < window.innerWidth;
				});
				w.classList.remove('m-cwait');
				var tw = gsap.fromTo(vis, { clipPath: 'inset(100% 0% 0% 0%)', y: 80 }, { clipPath: 'inset(0% 0% 0% 0%)', y: 0, duration: 1.4, ease: EASE, stagger: 0.12, clearProps: 'clipPath,transform' });
				/* Vangnet: nooit half zichtbaar blijven staan. */
				setTimeout(function () { if (tw.progress() < 1) { tw.progress(1); } gsap.set(vis, { clearProps: 'clipPath,transform' }); }, 2600);
				vis.forEach(function (s, i) {
					var im = s.querySelector('img');
					if (im) {
						gsap.fromTo(im, { scale: 1.35 }, { scale: 1, duration: 1.9, ease: EASE, delay: i * 0.12, clearProps: 'scale' });
					}
				});
			}
		});
	}

	/* Tekst-roll op knoppen en menu-items. */
	function roll(el) {
		if (el.getAttribute('data-m-roll') || el.children.length || !el.textContent.trim()) {
			return;
		}
		var t = esc(el.textContent.trim());
		el.setAttribute('data-m-roll', '1');
		el.innerHTML = '<span class="m-roll"><span class="m-roll-a">' + t + '</span><span class="m-roll-b" aria-hidden="true">' + t + '</span></span>';
	}

	/* Cursor met labels. */
	function cursor() {
		if (!desktop || cfg.cursor === false || document.querySelector('.m-cursor')) {
			return;
		}
		var c = document.createElement('div');
		c.className = 'm-cursor';
		c.setAttribute('aria-hidden', 'true');
		c.innerHTML = '<span class="m-cursor-dot"></span><span class="m-cursor-label"></span>';
		document.body.appendChild(c);
		html.classList.add('m-has-cursor');
		var lab = c.querySelector('.m-cursor-label');
		var xTo = gsap.quickTo(c, 'x', { duration: 0.5, ease: 'power3' });
		var yTo = gsap.quickTo(c, 'y', { duration: 0.5, ease: 'power3' });
		var last = '';
		function labelFor(t) {
			var own = t.closest('[data-cursor]');
			if (own) { return own.getAttribute('data-cursor'); }
			if (t.closest('.elementor-custom-embed-image-overlay, .e-hosted-video, .elementor-widget-video, .elementor-widget-media-carousel .swiper-slide, [data-elementor-lightbox-video]')) { return 'Play'; }
			if (t.closest('.e-gallery-item, .gallery-item, a[data-elementor-open-lightbox]')) { return 'Open'; }
			if (t.closest('.e-loop-item a, .e-loop-item .nzk-card, .elementor-widget-loop-grid .e-loop-item')) { return 'Bekijk'; }
			if (t.closest('.swiper') && !t.closest('a,button,.elementor-swiper-button')) { return 'Sleep'; }
			return '';
		}
		window.addEventListener('pointermove', function (e) {
			xTo(e.clientX);
			yTo(e.clientY);
			c.classList.add('is-on');
			var t = e.target && e.target.closest ? e.target : null;
			if (!t) { return; }
			var l = labelFor(t);
			if (l !== last) {
				last = l;
				lab.textContent = l;
			}
			c.classList.toggle('is-label', !!l);
			c.classList.toggle('is-link', !l && !!t.closest('a, button, summary, label, select, input, textarea, [role="button"], .elementor-swiper-button'));
			c.classList.toggle('is-btn', !l && !!t.closest('.elementor-button, .m-magnet, .m-play-close, .elementor-swiper-button, .dialog-close-button, .m-nocursor'));
		}, { passive: true });
		document.addEventListener('pointerover', function (e) { if (e.target && e.target.tagName === 'IFRAME') { c.classList.remove('is-on'); } }, { passive: true });
		document.addEventListener('pointerdown', function () { c.classList.add('is-down'); });
		document.addEventListener('pointerup', function () { c.classList.remove('is-down'); });
		document.addEventListener('pointerleave', function () { c.classList.remove('is-on'); });
		window.addEventListener('blur', function () { c.classList.remove('is-on'); });
	}

	/* Paginaovergang: vlak schuift erin, dan naar de volgende pagina. */
	function transitions() {
		if (cfg.overgang === false) {
			return;
		}
		document.addEventListener('click', function (e) {
			if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) {
				return;
			}
			var a = e.target.closest ? e.target.closest('a[href]') : null;
			if (!a || (a.target && a.target !== '_self') || a.hasAttribute('download') || a.closest('.e-gallery-item, [data-elementor-lightbox-slideshow], .elementor-lightbox, #wpadminbar')) {
				return;
			}
			var href = a.getAttribute('href') || '';
			if (!href || href.charAt(0) === '#' || /^(mailto|tel|javascript|sms|whatsapp):/i.test(href)) {
				return;
			}
			var u;
			try { u = new URL(a.href, location.href); } catch (err) { return; }
			if (u.origin !== location.origin || /^\/wp-(admin|login|json)/.test(u.pathname) || /\.(jpe?g|png|webp|gif|svg|pdf|zip|mp4|webm|docx?|xlsx?)$/i.test(u.pathname)) {
				return;
			}
			if (u.pathname === location.pathname && u.search === location.search) {
				return;
			}
			e.preventDefault();
			try { sessionStorage.setItem('m-veil', '1'); } catch (err) {}
			html.classList.remove('m-enter', 'm-enter-go');
			html.classList.add('m-leave');
			requestAnimationFrame(function () { requestAnimationFrame(function () { html.classList.add('m-leave-go'); }); });
			setTimeout(function () { location.href = u.href; }, 620);
		});
		window.addEventListener('pageshow', function (e) {
			if (e.persisted) {
				html.classList.remove('m-leave', 'm-leave-go', 'm-enter', 'm-enter-go');
			}
		});
	}

	/* Intro: header en hero. */
	function intro() {
		var head = all('.elementor-location-header .e-con > .elementor-element').filter(function (x) { return !x.closest('.e-off-canvas'); });
		if (head.length) {
			gsap.fromTo(head, { autoAlpha: 0, y: -30 }, { autoAlpha: 1, y: 0, duration: 1.2, ease: EASE, stagger: 0.08, delay: INTRO, clearProps: 'transform' });
		}
		if (!hero) {
			return;
		}
		var bg = hero.querySelector('.nzk-bg img, .m-hero-bg img');
		var content = all(':scope > .e-con-inner > .e-con, :scope > .e-con', hero).filter(function (x) { return !x.matches('.nzk-px-w'); });
		/* Hero-uitloop bij scrollen. */
		if (content.length) {
			gsap.to(content, { y: -120, opacity: 0.2, ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: true } });
		}
		if (bg) {
			gsap.to(bg.parentElement, { yPercent: 18, ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: true } });
		} else {
			hero.style.backgroundPositionY = '0px';
			gsap.to(hero, { backgroundPositionY: '30%', ease: 'none', scrollTrigger: { trigger: hero, start: 'top top', end: 'bottom top', scrub: true } });
		}
	}

	/* Footer komt omhoog uit de diepte. */
	function footer() {
		var f = document.querySelector('.elementor-location-footer');
		var inner = f ? f.querySelector(':scope > .e-con, :scope > .elementor-element') : null;
		if (!inner) {
			return;
		}
		/* Vaste elementen (zwevende knop, scrollbalk, label) uit het bewegende deel halen: een transform maakt van fixed anders "vast in de footer". */
		all('.elementor-element', inner).filter(function (e) { return getComputedStyle(e).position === 'fixed'; }).forEach(function (e) { f.appendChild(e); });
		gsap.fromTo(inner, { yPercent: -28 }, { yPercent: 0, ease: 'none', scrollTrigger: { trigger: f, start: 'top bottom', end: 'bottom bottom', scrub: true } });
	}

	/* FAQ: regels tekenen van links naar rechts. */
	function faq(acc) {
		var items = all('.e-n-accordion-item', acc).filter(claim);
		if (!items.length) {
			return;
		}
		gsap.set(items, { autoAlpha: 1, clipPath: 'inset(0% 100% 0% 0%)' });
		ST.batch(items, {
			start: 'top 92%', once: true,
			onEnter: function (b) {
				gsap.fromTo(b, { clipPath: 'inset(0% 100% 0% 0%)', x: -20 }, { clipPath: 'inset(0% 0% 0% 0%)', x: 0, duration: 0.8, ease: IO, stagger: 0.06, clearProps: 'clipPath,transform' });
			}
		});
	}

	/* Werkrij: eerst wat in beeld is, de rest in stukjes zodat de hoofdthread vrij blijft (lage TBT). */
	var queue = [];
	function q(el, fn) {
		queue.push({ el: el, fn: fn });
	}
	function flush(done) {
		var vh = window.innerHeight * 1.1;
		var first = [];
		var later = [];
		queue.forEach(function (t) {
			var r = t.el && t.el.getBoundingClientRect ? t.el.getBoundingClientRect() : { top: 0 };
			(r.top < vh ? first : later).push(t);
		});
		queue = [];
		first.forEach(function (t) { t.fn(); });
		/* De rest in rustige momenten (requestIdleCallback), zodat laden en eerste interactie vloeiend blijven. */
		var i = 0;
		var idle = window.requestIdleCallback
			? function (fn) { window.requestIdleCallback(fn, { timeout: 400 }); }
			: function (fn) { setTimeout(function () { fn(null); }, 16); };
		function step(deadline) {
			var start = performance.now();
			while (i < later.length && (deadline && deadline.timeRemaining && !deadline.didTimeout ? deadline.timeRemaining() > 3 : performance.now() - start < 6)) {
				later[i++].fn();
			}
			if (i < later.length) {
				idle(step);
			} else {
				done();
			}
		}
		if (later.length) { idle(step); } else { done(); }
	}

	var presets = {
		'm-split': function (el) { lines(el, false, delayFor(el)); },
		'm-chars': function (el) { lines(el, true, inHero(el) ? INTRO + 0.15 : 0.1); },
		'm-scrub': scrub,
		'm-up': function (el) { up(el, { delay: delayFor(el) }); },
		'm-stagger': function (el) { stagger(kids(el)); },
		'm-clip': clip,
		'm-parallax': function (el) { el.classList.add('m-img'); gsap.set(el.querySelector('img,video') || el, { scale: 1.18 }); parallax(el); },
		'm-zoom': zoom,
		'm-count': count,
		'm-tilt': tilt,
		'm-pixels': pixels,
		'm-spin': spin,
		'm-marquee': marquee,
		'm-steps': steps,
		'm-fan': fan,
		'm-logo': logo
	};

	function run(root) {
		Object.keys(presets).forEach(function (cls) {
			all('.' + cls, root).forEach(function (el) {
				if (claim(el)) {
					q(el, function () { presets[cls](el); });
				}
			});
		});
		all('.m-magnet .elementor-button, .m-magnet .elementor-icon, a.m-magnet, .m-magnet > a', root).forEach(magnet);
		all('.elementor-button-text, .elementor-nav-menu--main .elementor-item, .m-roll-me', root).forEach(roll);
		all('.e-loop-item > .e-con, .e-loop-item > .elementor-element, .nzk-review, .m-tilt3d', root).forEach(tilt3d);

		if (!auto) {
			return;
		}
		all('.pixel-grid', root).forEach(function (g) {
			var w = g.closest('.elementor-widget') || g;
			if (claim(w)) { q(w, function () { pixels(w); }); }
		});
		/* Oude scroll-reveal-klassen ook laten meekleuren. */
		all('.scroll-reveal-text', root).forEach(function (el) { if (claim(el)) { q(el, function () { scrub(el); }); } });
		all('.elementor-widget-heading .elementor-heading-title', root).forEach(function (t) {
			if (!/^H[12]$/.test(t.tagName) || t.closest(SKIP + ', .elementor-location-header, .e-loop-item')) {
				return;
			}
			var w = t.closest('.elementor-widget-heading');
			if (claimed.has(w) || !claim(t)) {
				return;
			}
			if (inTop(t)) {
				return;
			}
			var dl = delayFor(w);
			q(t, function () { lines(t, false, dl); });
		});
		all('.elementor-widget-text-editor', root).forEach(function (w) {
			if (w.closest('.elementor-location-header, .e-loop-item') || !claim(w)) {
				return;
			}
			if (inTop(w)) {
				return;
			}
			var dp = delayFor(w);
			q(w, function () { para(w, dp); });
		});
		all('.elementor-widget-button', root).forEach(function (w) {
			if (w.closest('.elementor-location-header, .e-loop-item') || !claim(w)) {
				return;
			}
			if (inTop(w)) {
				return;
			}
			var du = delayFor(w);
			q(w, function () { up(w, { delay: du, y: 30 }); });
		});
		all('.elementor-widget-loop-grid', root).forEach(function (g) {
			if (g.closest(SKIP) || inTop(g, true)) {
				return;
			}
			q(g, function () { stagger(all('.e-loop-item', g)); });
		});
		all('.elementor-widget-loop-carousel, .elementor-widget-media-carousel, .elementor-widget-image-carousel', root).forEach(function (w) {
			if (!w.closest('.m-marquee, .nzk-marquee')) {
				q(w, function () { carousel(w); });
			}
		});
		all('.e-n-accordion', root).forEach(function (a) { q(a, function () { faq(a); }); });
		all(CONTENT, root).forEach(function (doc) {
			all('.elementor-widget-image', doc).forEach(function (w) {
				if (w.closest(SKIP + ', .e-loop-item, .swiper, .nzk-bg, .nzk-card, .nzk-vert, .elementor-location-header, .elementor-location-footer') || !claim(w)) {
					return;
				}
				if (inTop(w)) {
					return;
				}
				q(w, function () { image(w); });
			});
		});
		if (desktop) {
			all('.elementor-button', root).forEach(function (b) {
				if (!b.closest('.elementor-location-header, .e-loop-item')) {
					magnet(b);
				}
			});
		}
	}

	/* Lightbox-video's in hun echte verhouding (Vimeo via oEmbed, eigen MP4 via metadata) en pas tonen als dat klopt. */
	function lightboxVideo() {
		var seen = new WeakSet();
		html.classList.add('m-lb');
		function apply(wrap, w, h) {
			if (w && h) {
				wrap.style.setProperty('--video-aspect-ratio', String(w / h));
				wrap.classList.toggle('elementor-video-portrait', h > w);
				wrap.classList.toggle('elementor-video-landscape', w >= h);
			}
			wrap.classList.add('m-ar-ok');
		}
		function fix(wrap) {
			if (seen.has(wrap)) { return; }
			var media = wrap.querySelector('iframe, video');
			if (!media) { return; }
			seen.add(wrap);
			/* De muis staat nu boven de speler (iframe): de eigen cursor krijgt daar geen bewegingen meer door, dus uit. */
			var cur = document.querySelector('.m-cursor');
			if (cur) { cur.classList.remove('is-on', 'is-label', 'is-link'); }
			setTimeout(function () { wrap.classList.add('m-ar-ok'); }, 1500);
			if (media.tagName === 'VIDEO') {
				if (media.videoWidth) { apply(wrap, media.videoWidth, media.videoHeight); return; }
				media.addEventListener('loadedmetadata', function () { apply(wrap, media.videoWidth, media.videoHeight); });
				return;
			}
			var src = media.getAttribute('src') || '';
			/* Direct afspelen bij openen (de klik is de toestemming van de bezoeker). */
			if (/vimeo\.com|youtube|youtu\.be/.test(src) && !/[?&]autoplay=1/.test(src)) {
				media.setAttribute('allow', 'autoplay; fullscreen; picture-in-picture; encrypted-media');
				src = src.replace(/([?&])autoplay=0/, '$1autoplay=1');
				if (!/[?&]autoplay=1/.test(src)) {
					var hash = src.indexOf('#') > -1 ? src.slice(src.indexOf('#')) : '';
					var base = hash ? src.slice(0, src.indexOf('#')) : src;
					src = base + (base.indexOf('?') > -1 ? '&' : '?') + 'autoplay=1' + hash;
				}
				media.setAttribute('src', src);
			}
			var vm = src.match(/player\.vimeo\.com\/video\/(\d+)/);
			if (vm) {
				var hash = (src.match(/[?&]h=([a-z0-9]+)/i) || [])[1];
				fetch('https://vimeo.com/api/oembed.json?url=' + encodeURIComponent('https://vimeo.com/' + vm[1] + (hash ? '/' + hash : '')))
					.then(function (r) { return r.json(); })
					.then(function (j) { apply(wrap, j.width, j.height); })
					.catch(function () { apply(wrap); });
				return;
			}
			if (/youtube|youtu\.be/.test(src)) {
				var short = /shorts/.test(src);
				apply(wrap, short ? 9 : 16, short ? 16 : 9);
				return;
			}
			apply(wrap);
		}
		function scan() {
			all('.elementor-lightbox .elementor-video-wrapper').forEach(fix);
		}
		new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
	}

	/* Video in het kader zelf afspelen (klasse m-play op de sectie met een lightbox-link): pixels en inhoud vervagen, video vult het kader. */
	function inlineVideo(el) {
		var a = el.querySelector('a[href*="elementor-action"][href*="lightbox"]');
		var url = '', type = '';
		if (!a) { return; }
		try {
			var j = JSON.parse(atob((decodeURIComponent(a.getAttribute('href')).match(/settings=([^&]+)/) || [])[1]));
			url = j.url || '';
			type = j.videoType || '';
		} catch (e) {}
		if (!url) { return; }
		a.setAttribute('role', 'button');
		a.setAttribute('aria-label', 'Video afspelen');
		var box = el.querySelector(':scope > .e-con-inner') || el;
		var stage = null;
		function parts() { return Array.prototype.slice.call(box.children).filter(function (c) { return c !== stage; }); }
		function close() {
			if (!stage) { return; }
			var st = stage;
			stage = null;
			gsap.to(st, { autoAlpha: 0, duration: 0.4, onComplete: function () { st.remove(); } });
			gsap.to(parts(), { autoAlpha: 1, duration: 0.6, delay: 0.2 });
			gsap.to(all('.pixel:not(.empty), .nzk-px i', el), { autoAlpha: 1, scale: 1, duration: 0.6, stagger: { each: 0.03, from: 'random' }, delay: 0.2 });
			a.focus({ preventScroll: true });
		}
		function open() {
			if (stage) { return; }
			stage = document.createElement('div');
			stage.className = 'm-play-stage';
			var media;
			if (type === 'hosted' || /\.(mp4|webm|mov)(\?|$)/i.test(url)) {
				media = document.createElement('video');
				media.controls = true;
				media.autoplay = true;
				media.playsInline = true;
				media.src = url;
			} else {
				media = document.createElement('iframe');
				media.allow = 'autoplay; fullscreen; picture-in-picture; encrypted-media';
				media.setAttribute('allowfullscreen', '');
				media.title = 'Video';
				media.src = url.replace('www.youtube.com/embed', 'www.youtube-nocookie.com/embed') + (url.indexOf('?') > -1 ? '&' : '?') + 'autoplay=1&rel=0&playsinline=1';
			}
			var x = document.createElement('button');
			x.type = 'button';
			x.className = 'm-play-close';
			x.setAttribute('aria-label', 'Video sluiten');
			x.textContent = '\u00d7';
			x.addEventListener('click', close);
			stage.appendChild(media);
			stage.appendChild(x);
			el.appendChild(stage);
			var px = all('.pixel:not(.empty), .nzk-px i', el);
			gsap.killTweensOf(px);
			gsap.to(px, { autoAlpha: 0, scale: 0.4, duration: 0.5, ease: 'power2.in', stagger: { each: 0.035, from: 'random' } });
			gsap.to(parts(), { autoAlpha: 0, duration: 0.45, delay: 0.15 });
			gsap.fromTo(stage, { autoAlpha: 0 }, { autoAlpha: 1, duration: 0.7, delay: 0.45, ease: 'power2.out' });
			x.focus({ preventScroll: true });
		}
		a.addEventListener('click', function (e) {
			e.preventDefault();
			e.stopImmediatePropagation();
			open();
		}, true);
		document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });
		ST.create({ trigger: el, start: 'top bottom', end: 'bottom top', onLeave: close, onLeaveBack: close });
	}

	/* Eén gebundelde herberekening in plaats van meerdere achter elkaar. */
	var refreshT;
	function refreshSoon() {
		clearTimeout(refreshT);
		refreshT = setTimeout(function () { ST.refresh(); }, 200);
	}

	function init() {
		/* Eerst wat de bezoeker direct ziet; cursor, overgangen, video en footer in een volgende beurt. */
		transitions();
		if (auto) {
			intro();
		}
		run(document);
		setTimeout(function () {
			cursor();
			all('.m-play').forEach(inlineVideo);
			lightboxVideo();
			if (auto) {
				footer();
			}
		}, 0);
		flush(function () {
			pixelLife();
			html.classList.add('m-ready');
			html.classList.remove('m-on');
			refreshSoon();
		});

		if (auto && 'MutationObserver' in window) {
			var mo = new MutationObserver(function (list) {
				var added = [];
				list.forEach(function (m) {
					Array.prototype.forEach.call(m.addedNodes, function (node) {
						if (node.nodeType === 1 && node.classList.contains('e-loop-item') && !node.classList.contains('swiper-slide') && !node.closest('.swiper')) {
							added.push(node);
						}
					});
				});
				if (added.length) {
					stagger(added);
					added.forEach(function (a) { all(':scope > .e-con', a).forEach(tilt3d); all('.elementor-button-text', a).forEach(roll); });
					refreshSoon();
				}
			});
			all('.elementor-loop-container').forEach(function (c) {
				mo.observe(c, { childList: true });
			});
		}

		if ('ResizeObserver' in window) {
			var t;
			var lastH = document.body.scrollHeight;
			new ResizeObserver(function () {
				var hNow = document.body.scrollHeight;
				if (Math.abs(hNow - lastH) < 2) {
					return;
				}
				lastH = hNow;
				clearTimeout(t);
				refreshSoon();
			}).observe(document.body);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
