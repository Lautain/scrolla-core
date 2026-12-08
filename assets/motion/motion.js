/*!
 * scrolla core · motion
 * Animaties op basis van CSS-klassen (zie includes/modules/motion.php).
 * Vereist gsap, ScrollTrigger en (optioneel) SplitText.
 */
(function () {
	'use strict';

	var html = document.documentElement;
	var gsap = window.gsap;
	var ST = window.ScrollTrigger;
	var Split = window.SplitText;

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

	var EASE = 'expo.out';
	var auto = html.classList.contains('m-auto');
	var desktop = window.matchMedia('(min-width: 992px) and (hover: hover) and (pointer: fine)').matches;
	var claimed = typeof WeakSet === 'function' ? new WeakSet() : { has: function () { return false; }, add: function () {} };
	var order = typeof Map === 'function' ? new Map() : null;

	function all(sel, root) {
		return Array.prototype.slice.call((root || document).querySelectorAll(sel));
	}

	function claim(el) {
		if (!el || claimed.has(el) || el.closest('.m-none')) {
			return false;
		}
		claimed.add(el);
		return true;
	}

	/* Vertraging op volgorde binnen dezelfde container, zodat kop, tekst en knop na elkaar komen. */
	function delayFor(el) {
		if (!order) {
			return 0;
		}
		var box = el.parentElement ? el.parentElement.closest('.e-con') : null;
		if (!box) {
			return 0;
		}
		var n = order.get(box) || 0;
		order.set(box, n + 1);
		return Math.min(n * 0.12, 0.6);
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

	function up(el, opts) {
		opts = opts || {};
		gsap.fromTo(el, { autoAlpha: 0, y: opts.y || 40 }, {
			autoAlpha: 1,
			y: 0,
			duration: 1.1,
			delay: opts.delay || 0,
			ease: EASE,
			clearProps: 'transform',
			scrollTrigger: trigger(el)
		});
	}

	function lines(el, chars, delay) {
		var t = title(el);
		if (!Split) {
			up(el, { delay: delay });
			return;
		}
		Split.create(t, {
			type: chars ? 'lines,words,chars' : 'lines',
			mask: 'lines',
			linesClass: 'm-line',
			autoSplit: true,
			onSplit: function (s) {
				gsap.set([el, t], { autoAlpha: 1 });
				return gsap.from(chars ? s.chars : s.lines, {
					yPercent: 115,
					rotate: chars ? 6 : 0,
					duration: chars ? 1.1 : 1.25,
					delay: delay || 0,
					ease: EASE,
					stagger: chars ? 0.022 : 0.1,
					scrollTrigger: trigger(t)
				});
			}
		});
	}

	function scrub(el) {
		var t = title(el);
		if (!Split) {
			return;
		}
		var s = new Split(t, { type: 'words' });
		gsap.fromTo(s.words, { opacity: 0.16 }, {
			opacity: 1,
			ease: 'none',
			stagger: 0.1,
			scrollTrigger: { trigger: t, start: 'top 82%', end: 'bottom 48%', scrub: true }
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
		gsap.set(items, { autoAlpha: 0, y: 60 });
		ST.batch(items, {
			start: 'top 92%',
			once: true,
			onEnter: function (batch) {
				gsap.to(batch, { autoAlpha: 1, y: 0, duration: 1.1, ease: EASE, stagger: 0.12, overwrite: true, clearProps: 'transform' });
			}
		});
	}

	function clip(el) {
		var media = el.querySelector('img,video,iframe');
		gsap.set(el, { autoAlpha: 1 });
		var tl = gsap.timeline({ scrollTrigger: trigger(el, 'top 85%') });
		tl.fromTo(el, { clipPath: 'inset(14% 10% 14% 10%)' }, { clipPath: 'inset(0% 0% 0% 0%)', duration: 1.5, ease: 'expo.inOut', clearProps: 'clipPath' });
		if (media) {
			tl.fromTo(media, { scale: 1.3 }, { scale: 1, duration: 1.8, ease: EASE, clearProps: 'scale' }, 0);
		}
	}

	function parallax(el) {
		var media = el.querySelector('img,video') || el;
		gsap.fromTo(media, { yPercent: -7, scale: 1.16 }, {
			yPercent: 7,
			ease: 'none',
			scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: true }
		});
	}

	function zoom(el) {
		var media = el.querySelector('img,video') || el;
		gsap.fromTo(media, { scale: 1.14 }, { scale: 1, duration: 2.4, ease: 'power3.out' });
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
			gsap.to(o, { p: 1, duration: 1.8, ease: 'power2.out', onUpdate: render, onComplete: function () { node.nodeValue = orig; }, scrollTrigger: trigger(el) });
		});
	}

	function tilt(el) {
		var items = kids(el);
		gsap.fromTo(items, { autoAlpha: 0, y: 140, rotation: '+=14' }, {
			autoAlpha: 1,
			y: 0,
			rotation: '-=14',
			duration: 1.4,
			ease: EASE,
			stagger: 0.14,
			scrollTrigger: trigger(el, 'top 80%')
		});
	}

	function pixels(el) {
		var items = kids(el);
		gsap.fromTo(items, { autoAlpha: 0, scale: 0.4 }, {
			autoAlpha: 1,
			scale: 1,
			duration: 0.9,
			ease: 'back.out(1.7)',
			stagger: { each: 0.07, from: 'random' },
			scrollTrigger: trigger(el, 'top 90%')
		});
		gsap.to(items, {
			y: function (i) { return (i % 2 ? -1 : 1) * (30 + (i % 3) * 18); },
			ease: 'none',
			scrollTrigger: { trigger: el, start: 'top bottom', end: 'bottom top', scrub: 1 }
		});
	}

	function spin(el) {
		var t = el.querySelector('svg,img') || el;
		var tw = gsap.to(t, { rotation: 360, duration: 26, ease: 'none', repeat: -1 });
		ST.create({
			trigger: el,
			start: 'top bottom',
			end: 'bottom top',
			onUpdate: function (s) {
				var v = Math.min(Math.abs(s.getVelocity()) / 250, 8);
				gsap.to(tw, { timeScale: 1 + v, duration: 0.25, overwrite: true, onComplete: function () {
					gsap.to(tw, { timeScale: 1, duration: 1.2, overwrite: true });
				} });
			}
		});
	}

	function magnet(btn) {
		if (!desktop || !claim(btn)) {
			return;
		}
		var xTo = gsap.quickTo(btn, 'x', { duration: 0.5, ease: 'power3.out' });
		var yTo = gsap.quickTo(btn, 'y', { duration: 0.5, ease: 'power3.out' });
		btn.addEventListener('pointermove', function (e) {
			var r = btn.getBoundingClientRect();
			xTo((e.clientX - r.left - r.width / 2) * 0.22);
			yTo((e.clientY - r.top - r.height / 2) * 0.35);
		});
		btn.addEventListener('pointerleave', function () {
			gsap.to(btn, { x: 0, y: 0, duration: 0.9, ease: 'elastic.out(1, 0.4)', overwrite: true });
		});
	}

	var presets = {
		'm-split': function (el) { lines(el, false, delayFor(el)); },
		'm-chars': function (el) { lines(el, true, 0.15); },
		'm-scrub': scrub,
		'm-up': function (el) { up(el, { delay: delayFor(el) }); },
		'm-stagger': function (el) { stagger(kids(el)); },
		'm-clip': clip,
		'm-parallax': parallax,
		'm-zoom': zoom,
		'm-count': count,
		'm-tilt': tilt,
		'm-pixels': pixels,
		'm-spin': spin
	};

	function run(root) {
		Object.keys(presets).forEach(function (cls) {
			all('.' + cls, root).forEach(function (el) {
				if (claim(el)) {
					presets[cls](el);
				}
			});
		});
		all('.m-magnet .elementor-button, a.m-magnet, .m-magnet > a', root).forEach(magnet);

		if (!auto) {
			return;
		}
		var skip = '[data-elementor-type="popup"], .e-off-canvas, .elementor-location-header';
		all('.elementor-widget-heading .elementor-heading-title', root).forEach(function (t) {
			if (!/^H[12]$/.test(t.tagName) || t.closest(skip)) {
				return;
			}
			var w = t.closest('.elementor-widget-heading');
			if (claimed.has(w) || !claim(t)) {
				return;
			}
			lines(t, false, delayFor(w));
		});
		all('.elementor-widget-text-editor, .elementor-widget-button', root).forEach(function (w) {
			if (w.closest(skip) || !claim(w)) {
				return;
			}
			up(w, { delay: delayFor(w), y: 30 });
		});
		all('.elementor-widget-loop-grid', root).forEach(function (g) {
			if (g.closest(skip) || g.closest('.m-none')) {
				return;
			}
			stagger(all('.e-loop-item', g));
		});
		if (desktop) {
			all('.elementor-button', root).forEach(function (b) {
				if (!b.closest(skip)) {
					magnet(b);
				}
			});
		}
	}

	function init() {
		run(document);
		html.classList.add('m-ready');
		html.classList.remove('m-on');

		/* Nieuwe loop-items (meer laden) ook animeren. */
		if (auto && 'MutationObserver' in window) {
			var mo = new MutationObserver(function (list) {
				var added = [];
				list.forEach(function (m) {
					Array.prototype.forEach.call(m.addedNodes, function (node) {
						if (node.nodeType === 1 && node.classList.contains('e-loop-item')) {
							added.push(node);
						}
					});
				});
				if (added.length) {
					stagger(added);
					ST.refresh();
				}
			});
			all('.elementor-loop-container').forEach(function (c) {
				mo.observe(c, { childList: true });
			});
		}

		/* Hoogte verandert (lazy afbeeldingen, Toon meer): posities opnieuw berekenen. */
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
				t = setTimeout(function () { ST.refresh(); }, 150);
			}).observe(document.body);
		}
		window.addEventListener('load', function () { ST.refresh(); });
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
