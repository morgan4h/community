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
	<link rel="stylesheet" href="style.css">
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
						<a class="feature-link" href="https://discord.gg/p9UBMdF6U" target="_blank" rel="noopener noreferrer">Join the conversation <span aria-hidden="true">↗</span></a>
					</div>
				</article>
				<article class="feature-section movie-section">
					<div class="feature-image"><img src="pic/movie.jpg" alt="Popcorn ready for a movie night" loading="lazy"></div>
					<div class="feature-copy">
						<div class="feature-kicker">02 · Movie nights</div>
						<h3>Press play together.</h3>
						<p>Pick a film, grab your snacks, and turn a quiet night into a shared watch party with the community.</p>
						<a class="feature-link" href="watch.php">Join a watch party <span aria-hidden="true">↗</span></a>
					</div>
				</article>
				<article class="feature-section stream-section">
					<div class="feature-image"><img src="pic/kick.jpeg" alt="Neon gaming setup for a live stream" loading="lazy"></div>
					<div class="feature-copy">
						<div class="feature-kicker">03 · Live on Kick</div>
						<h3>Watch the next stream.</h3>
						<p>Drop into the live chat, catch the action, and share the moment with everyone watching.</p>
						<a class="feature-link" href="https://kick.com/tmk4h" target="_blank" rel="noopener noreferrer">Watch on Kick <span aria-hidden="true">↗</span></a>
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
</body>
</html>