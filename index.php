<?php
$pageTitle = 'TMK Community — Find your people';
?>
<!doctype html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="theme-color" content="#050608">
	<meta name="description" content="Join TMK's open community for free conversation, movie nights, and live streams with YouTube creator @tmk4h.">
	<title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
	<style>
		:root {
			color-scheme: dark;
			--bg: #050608;
			--panel: #111318;
			--muted: #a4a8b2;
			--text: #f5f7fb;
			--accent: #68aaff;
			--line: rgba(255, 255, 255, .1);
		}

		* { box-sizing: border-box; }
		html { scroll-behavior: smooth; }
		body {
			margin: 0;
			background: var(--bg);
			color: var(--text);
			font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
			line-height: 1.5;
		}
		a { color: inherit; text-decoration: none; }
		.shell { width: min(1120px, calc(100% - 48px)); margin: 0 auto; }

		.brand { display: inline-flex; align-items: center; gap: 11px; font-size: 19px; font-weight: 800; letter-spacing: -.04em; }
		.brand-mark {
			display: grid;
			width: 35px;
			height: 35px;
			place-items: center;
			border-radius: 12px;
			background: #1877f2;
			color: #fff;
			font-size: 18px;
			font-weight: 900;
		}
		.site-header {
			position: sticky;
			top: 0;
			z-index: 20;
			border-bottom: 1px solid var(--line);
			background: rgba(5, 6, 8, .88);
			-webkit-backdrop-filter: blur(18px);
			backdrop-filter: blur(18px);
		}
		.site-nav {
			display: flex;
			min-height: 76px;
			align-items: center;
			justify-content: space-between;
		}
		.nav-links {
			display: flex;
			flex: 1;
			align-items: center;
			justify-content: space-evenly;
			margin-left: clamp(24px, 8vw, 130px);
		}
		.nav-links a { padding: 10px 12px; color: var(--muted); font-size: 14px; transition: color .2s; }
		.nav-links a:hover { color: var(--text); }
		.footer-links a:hover { color: var(--text); }

		.hero {
			position: relative;
			isolation: isolate;
			min-height: 650px;
			display: flex;
			align-items: center;
			justify-content: center;
			overflow: hidden;
			padding: 100px 0 120px;
			text-align: center;
		}
		.hero::after {
			position: absolute;
			z-index: -1;
			top: 25px;
			left: 50%;
			width: 700px;
			height: 600px;
			border-radius: 50%;
			background: radial-gradient(circle, rgba(0, 102, 255, .2), rgba(84, 155, 255, .08) 42%, transparent 72%);
			content: "";
			filter: blur(12px);
			transform: translateX(-50%);
		}
		.hero-copy { position: relative; z-index: 1; max-width: 820px; }
		.eyebrow { display: inline-flex; align-items: center; gap: 9px; color: var(--accent); font-size: 12px; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; }
		.eyebrow::before { width: 6px; height: 6px; border-radius: 50%; background: currentColor; content: ""; }
		h1 { margin: 26px auto 22px; max-width: 850px; font-size: clamp(58px, 10vw, 112px); font-weight: 700; line-height: .98; letter-spacing: -.075em; }
		h1 span { color: var(--accent); }
		.hero p { max-width: 560px; margin: 0 auto; color: var(--muted); font-size: clamp(17px, 2vw, 21px); }
		.hero-actions { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px; margin-top: 32px; }
		.button { display: inline-flex; min-height: 48px; align-items: center; justify-content: center; gap: 10px; padding: 0 21px; border: 1px solid transparent; border-radius: 999px; font-size: 14px; font-weight: 600; transition: transform .2s, background .2s; }
		.button:hover { transform: translateY(-2px); }
		.button-primary { background: #1877f2; color: #fff; }
		.button-secondary { border-color: var(--line); background: rgba(255, 255, 255, .04); color: var(--text); }
		.arrow { font-size: 18px; line-height: 1; }

		.section-heading { display: flex; align-items: end; justify-content: space-between; gap: 24px; margin-bottom: 30px; }
		.section-heading h2 { margin: 10px 0 0; font-size: clamp(32px, 5vw, 52px); line-height: 1.05; letter-spacing: -.06em; }
		.section-heading p { max-width: 350px; margin: 0; color: var(--muted); font-size: 15px; }
		.experiences { padding: 0 0 120px; }
		.feature-list { display: grid; gap: 34px; }
		.feature-section {
			position: relative;
			min-height: 430px;
			display: grid;
			grid-template-columns: 1.05fr .95fr;
			align-items: center;
			gap: clamp(24px, 5vw, 64px);
			padding: 26px;
			border: 1px solid rgba(255, 255, 255, .1);
			border-radius: 32px;
			background: linear-gradient(140deg, rgba(22, 38, 62, .68), rgba(11, 14, 20, .84));
			box-shadow: 0 24px 80px rgba(0, 0, 0, .34), inset 0 1px rgba(255, 255, 255, .08);
			-webkit-backdrop-filter: blur(22px);
			backdrop-filter: blur(22px);
			transition: transform .7s cubic-bezier(.2, .75, .25, 1), border-color .3s, box-shadow .3s, opacity .7s;
		}
		.feature-section:hover { transform: translateY(-5px); border-color: rgba(104, 170, 255, .38); box-shadow: 0 30px 90px rgba(0, 56, 125, .22), inset 0 1px rgba(255, 255, 255, .12); }
		.feature-section:nth-child(even) .feature-image { order: 2; }
		.feature-section:nth-child(even) .feature-copy { order: 1; }
		.feature-image { position: relative; min-height: 360px; overflow: hidden; border: 1px solid rgba(255, 255, 255, .12); border-radius: 24px; background: #101725; }
		.feature-image::after { position: absolute; inset: 0; background: linear-gradient(180deg, rgba(18, 83, 170, .04), rgba(5, 9, 18, .24)); content: ""; pointer-events: none; }
		.stream-section .feature-image::after { background: linear-gradient(135deg, rgba(28, 102, 255, .23), rgba(4, 28, 82, .34)); }
		.feature-image img { display: block; width: 100%; height: 100%; min-height: 360px; position: absolute; inset: 0; object-fit: cover; transition: transform 1s cubic-bezier(.2, .75, .25, 1), filter .5s; }
		.feature-section:hover .feature-image img { transform: scale(1.045); filter: saturate(1.08); }
		.discord-section .feature-image img { object-position: center 42%; }
		.movie-section .feature-image img { object-position: center; }
		.stream-section .feature-image img { object-position: center; }
		.feature-copy { padding: 24px clamp(4px, 2vw, 24px); }
		.feature-kicker { color: var(--accent); font-size: 12px; font-weight: 750; letter-spacing: .16em; text-transform: uppercase; }
		.feature-copy h3 { margin: 16px 0 12px; font-size: clamp(31px, 4vw, 48px); line-height: 1.04; letter-spacing: -.055em; }
		.feature-copy p { max-width: 440px; margin: 0 0 24px; color: var(--muted); font-size: 16px; }
		.feature-link { display: inline-flex; min-height: 46px; align-items: center; gap: 10px; padding: 0 18px; border: 1px solid rgba(104, 170, 255, .28); border-radius: 999px; background: rgba(44, 113, 204, .16); color: #b7d6ff; font-size: 14px; font-weight: 650; transition: background .2s, border-color .2s; }
		.feature-link:hover { border-color: rgba(104, 170, 255, .65); background: rgba(44, 113, 204, .28); }
		.js .feature-section { opacity: 0; transform: translateY(28px); }
		.js .feature-section.is-visible { opacity: 1; transform: translateY(0); }

		.sponsors { padding: 0 0 110px; }
		.sponsor-panel {
			position: relative;
			overflow: hidden;
			padding: 64px 42px;
			border: 1px solid rgba(255, 255, 255, .12);
			border-radius: 28px;
			background: linear-gradient(145deg, #147ce5, #0056b8);
			text-align: center;
			box-shadow: 0 18px 48px rgba(0, 102, 204, .16);
		}
		.sponsor-panel::after { position: absolute; inset: 0; background: linear-gradient(115deg, transparent 20%, rgba(255, 255, 255, .1), transparent 80%); content: ""; pointer-events: none; }
		.sponsor-label { position: relative; z-index: 1; color: rgba(255, 255, 255, .8); font-size: 12px; font-weight: 600; letter-spacing: .16em; text-transform: uppercase; }
		.sponsor-names { position: relative; z-index: 1; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 18px 34px; margin-top: 25px; }
		.sponsor-name { color: #fff; font-size: clamp(36px, 6vw, 68px); font-weight: 650; line-height: 1; letter-spacing: -.065em; }
		.sponsor-divider { color: rgba(255, 255, 255, .65); font-size: 24px; font-weight: 300; }
		.sponsor-note { position: relative; z-index: 1; margin: 20px 0 0; color: rgba(255, 255, 255, .82); font-size: 14px; }

		footer { border-top: 1px solid var(--line); background: #050608; }
		.footer-inner { min-height: 86px; display: flex; align-items: center; justify-content: space-between; gap: 20px; color: var(--muted); font-size: 12px; }
		.footer-inner .brand { color: var(--text); font-size: 16px; }
		.footer-inner .brand-mark { width: 29px; height: 29px; border-radius: 10px; font-size: 15px; }
		.footer-links { display: flex; gap: 20px; }

		@media (max-width: 760px) {
			.shell { width: min(100% - 36px, 560px); }
			.site-nav { min-height: 68px; }
			.brand { gap: 8px; font-size: 16px; }
			.brand-mark { width: 31px; height: 31px; border-radius: 10px; }
			.nav-links { margin-left: 12px; }
			.nav-links a { padding: 9px 5px; font-size: 12px; }
			.hero { min-height: 560px; padding: 75px 0; }
			.hero::after { top: 30px; }
			.hero p { font-size: 16px; }
			.section-heading { align-items: start; flex-direction: column; }
			.feature-list { gap: 20px; }
			.feature-section { grid-template-columns: 1fr; gap: 18px; min-height: 0; padding: 14px; border-radius: 26px; }
			.feature-section:nth-child(even) .feature-image, .feature-section:nth-child(even) .feature-copy { order: initial; }
			.feature-image, .feature-image img { min-height: 250px; }
			.feature-copy { padding: 12px 10px 18px; }
			.feature-copy h3 { font-size: 34px; }
			.experiences { padding-bottom: 78px; }
			.sponsor-panel { padding: 44px 24px; }
			.sponsor-names { gap: 16px; }
			.sponsor-divider { display: none; }
			.sponsor-name { width: 100%; }
			.footer-inner { align-items: flex-start; flex-direction: column; justify-content: center; padding: 22px 0; }
		}
		@media (prefers-reduced-motion: reduce) {
			html { scroll-behavior: auto; }
			*, *::before, *::after { scroll-behavior: auto !important; transition-duration: .01ms !important; animation-duration: .01ms !important; }
			.js .feature-section { opacity: 1; transform: none; }
		}
	</style>
</head>
<body>
	<header class="site-header">
		<nav class="shell site-nav" aria-label="Main navigation">
			<a class="brand" href="#home" aria-label="TMK4H home"><span class="brand-mark" aria-hidden="true">T</span><span>TMK4H</span></a>
			<div class="nav-links">
				<a href="#home">Home</a>
				<a href="#community">Community</a>
				<a href="#sponsors">Sponsors</a>
			</div>
		</nav>
	</header>
	<main id="home">
		

		<section class="shell experiences" id="community">
			<div class="feature-list">
				<article class="feature-section discord-section">
					<div class="feature-image"><img src="pic/images.jpeg" alt="Colorful illustrated character representing the community" loading="lazy"></div>
					<div class="feature-copy">
						<div class="feature-kicker">01 · Community</div>
						<h3>Open conversation.</h3>
						<p>Meet the crew and speak freely. Different opinions are welcome—share your thoughts, listen to others, and keep it respectful.</p>
						<a class="feature-link" href="https://discord.com/" target="_blank" rel="noopener noreferrer">Join the conversation <span aria-hidden="true">↗</span></a>
					</div>
				</article>
				<article class="feature-section movie-section">
					<div class="feature-image"><img src="pic/movie.jpg" alt="Popcorn ready for a movie night" loading="lazy"></div>
					<div class="feature-copy">
						<div class="feature-kicker">02 · Movie nights</div>
						<h3>Press play together.</h3>
						<p>Pick a film, grab your snacks, and turn a quiet night into a shared watch party with the community.</p>
						<a class="feature-link" href="https://discord.com/" target="_blank" rel="noopener noreferrer">Join a watch party <span aria-hidden="true">↗</span></a>
					</div>
				</article>
				<article class="feature-section stream-section">
					<div class="feature-image"><img src="pic/kick.jpeg" alt="Neon gaming setup for a live stream" loading="lazy"></div>
					<div class="feature-copy">
						<div class="feature-kicker">03 · Live on Kick</div>
						<h3>Watch the next stream.</h3>
						<p>Drop into the live chat, catch the action, and share the moment with everyone watching.</p>
						<a class="feature-link" href="https://kick.com/" target="_blank" rel="noopener noreferrer">Watch on Kick <span aria-hidden="true">↗</span></a>
					</div>
				</article>
			</div>
		</section>

		<section class="shell sponsors" id="sponsors" aria-labelledby="sponsors-title">
			<div class="sponsor-panel">
				<div class="sponsor-label" id="sponsors-title">Proudly supported by</div>
				<div class="sponsor-names" aria-label="Sponsors: Sofai 4H and Morgnan 4H">
					<div class="sponsor-name">SOFAI 4H</div>
					<div class="sponsor-divider" aria-hidden="true">×</div>
					<div class="sponsor-name">MORGNAN 4H</div>
				</div>
				<p class="sponsor-note">Thanks for supporting the community.</p>
			</div>
		</section>
	</main>

	<footer>
		<div class="shell footer-inner">
			<a class="brand" href="#home"><span class="brand-mark" aria-hidden="true">T</span><span>TMK COMMUNITY</span></a>
			<div>© <?= date('Y') ?> TMK Community. Made for hanging out.</div>
			<div class="footer-links">
				<a href="https://www.youtube.com/@tmk4h" target="_blank" rel="noopener noreferrer">YouTube ↗</a>
				<a href="https://discord.com/" target="_blank" rel="noopener noreferrer">Discord ↗</a>
				<a href="https://kick.com/" target="_blank" rel="noopener noreferrer">Kick ↗</a>
			</div>
		</div>
	</footer>
<script>
	if ('IntersectionObserver' in window) {
		document.body.classList.add('js');
		const featureObserver = new IntersectionObserver((entries, observer) => {
			entries.forEach((entry) => {
				if (entry.isIntersecting) {
					entry.target.classList.add('is-visible');
					observer.unobserve(entry.target);
				}
			});
		}, { threshold: 0.16 });
		document.querySelectorAll('.feature-section').forEach((section) => featureObserver.observe(section));
	}
</script>
</body>
</html>