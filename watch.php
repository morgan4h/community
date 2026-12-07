<?php
date_default_timezone_set('UTC');

$databaseFile = __DIR__ . '/watch-data.json';
$legacyCommentsFile = __DIR__ . '/watch-comments.json';
$allowedLabels = ['Scene', 'Reaction', 'Question', 'Technical'];
$allowedReactions = ['👍', '❤️', '😂'];

function sendJson($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function nextShowStart($now)
{
    $today = new DateTimeImmutable(gmdate('Y-m-d', (int) $now) . ' 20:00:00', new DateTimeZone('UTC'));
    $todayTimestamp = $today->getTimestamp();
    if ($now >= $todayTimestamp && $now < $todayTimestamp + 7200) {
        return $todayTimestamp;
    }
    return $now < $todayTimestamp ? $todayTimestamp : $todayTimestamp + 86400;
}

function newWatchData($comments = [])
{
    $now = microtime(true);
    return [
        'version' => 1,
        'playback' => [
            'status' => 'scheduled',
            'position' => 0,
            'updated_at' => $now,
            'start_at' => nextShowStart($now),
        ],
        'comments' => array_values($comments),
    ];
}

function withWatchData($file, $legacyFile, $callback, $save = false)
{
    $handle = fopen($file, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        sendJson(['error' => 'The watch room database is unavailable. Check that PHP can write to this folder.'], 500);
    }

    rewind($handle);
    $decoded = json_decode(stream_get_contents($handle), true);
    $initialized = !is_array($decoded) || !isset($decoded['playback'], $decoded['comments']);
    if ($initialized) {
        $legacy = is_file($legacyFile) ? json_decode(file_get_contents($legacyFile), true) : [];
        $legacy = is_array($legacy) ? $legacy : [];
        $data = newWatchData($legacy);
    } else {
        $data = $decoded;
    }

    $result = $callback($data);
    if ($save || $initialized) {
        rewind($handle);
        ftruncate($handle, 0);
        fwrite($handle, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        fflush($handle);
    }
    flock($handle, LOCK_UN);
    fclose($handle);
    return $result;
}

function playbackSnapshot($playback, $now)
{
    $status = $playback['status'] ?? 'scheduled';
    $position = max(0, (float) ($playback['position'] ?? 0));
    $startAt = isset($playback['start_at']) ? (int) $playback['start_at'] : 0;
    if ($status === 'scheduled') {
        if ($now >= $startAt) {
            $position += $now - $startAt;
            $status = 'playing';
        }
    } elseif ($status === 'playing') {
        $position += max(0, $now - (float) ($playback['updated_at'] ?? $now));
    }
    return [
        'status' => $status,
        'position' => round($position, 3),
        'start_at' => $startAt,
        'server_time' => round($now * 1000),
    ];
}

function formatTimecode($seconds)
{
    $seconds = max(0, (int) floor($seconds));
    return sprintf('%02d:%02d', intdiv($seconds, 60), $seconds % 60);
}

$api = $_GET['api'] ?? '';
if ($api === 'state' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $state = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) {
        return playbackSnapshot($data['playback'], microtime(true));
    });
    sendJson($state);
}

if ($api === 'comments') {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $comments = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) {
            return $data['comments'];
        });
        sendJson(['comments' => $comments]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: GET, POST');
        sendJson(['error' => 'Method not allowed.'], 405);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? 'comment';
    $visitorId = trim((string) ($input['visitorId'] ?? ''));

    if ($action === 'reaction') {
        $commentId = (string) ($input['commentId'] ?? '');
        $reaction = (string) ($input['reaction'] ?? '');
        if (!in_array($reaction, $allowedReactions, true) || !preg_match('/^[a-zA-Z0-9-]{16,64}$/', $visitorId) || $commentId === '') {
            sendJson(['error' => 'Invalid reaction.'], 422);
        }
        $updated = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) use ($commentId, $reaction, $visitorId) {
            foreach ($data['comments'] as &$comment) {
                if (($comment['id'] ?? '') !== $commentId) {
                    continue;
                }
                if (!isset($comment['reactions']) || !is_array($comment['reactions'])) {
                    $comment['reactions'] = [];
                }
                $reactors = $comment['reactions'][$reaction] ?? [];
                $reactors = is_array($reactors) ? array_values(array_unique($reactors)) : [];
                $index = array_search($visitorId, $reactors, true);
                if ($index === false) {
                    $reactors[] = $visitorId;
                } else {
                    unset($reactors[$index]);
                }
                $comment['reactions'][$reaction] = array_values($reactors);
                unset($comment);
                return true;
            }
            unset($comment);
            return false;
        }, true);
        if (!$updated) {
            sendJson(['error' => 'That comment could not be found.'], 404);
        }
        sendJson(['ok' => true]);
    }

    if (!in_array($action, ['comment', 'reply'], true)) {
        sendJson(['error' => 'Unknown comment action.'], 422);
    }
    $name = trim((string) ($input['name'] ?? ''));
    $message = trim((string) ($input['message'] ?? ''));
    $label = (string) ($input['label'] ?? '');
    if ($name === '' || strlen($name) > 48 || $message === '' || strlen($message) > 600 || ($action === 'comment' && !in_array($label, $allowedLabels, true))) {
        sendJson(['error' => 'Add a name and a comment, then choose a valid label.'], 422);
    }

    if ($action === 'reply') {
        $parentId = (string) ($input['commentId'] ?? '');
        if ($parentId === '') {
            sendJson(['error' => 'Choose a comment to reply to.'], 422);
        }
        $reply = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) use ($parentId, $name, $message) {
            foreach ($data['comments'] as &$parent) {
                if (($parent['id'] ?? '') !== $parentId) {
                    continue;
                }
                $replies = isset($parent['replies']) && is_array($parent['replies']) ? $parent['replies'] : [];
                if (count($replies) >= 100) {
                    unset($parent);
                    return null;
                }
                $timeline = playbackSnapshot($data['playback'], microtime(true));
                $reply = [
                    'id' => bin2hex(random_bytes(8)),
                    'name' => $name,
                    'message' => $message,
                    'timecode' => formatTimecode($timeline['position']),
                    'createdAt' => gmdate('c'),
                ];
                $replies[] = $reply;
                $parent['replies'] = $replies;
                unset($parent);
                return $reply;
            }
            unset($parent);
            return null;
        }, true);
        if (!$reply) {
            sendJson(['error' => 'Reply could not be saved. The comment may be missing or full.'], 404);
        }
        sendJson(['reply' => $reply]);
    }

    $comment = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) use ($name, $message, $label) {
        $timeline = playbackSnapshot($data['playback'], microtime(true));
        $comment = [
            'id' => bin2hex(random_bytes(8)),
            'name' => $name,
            'message' => $message,
            'label' => $label,
            'timecode' => formatTimecode($timeline['position']),
            'createdAt' => gmdate('c'),
            'reactions' => [],
            'replies' => [],
        ];
        $data['comments'][] = $comment;
        $data['comments'] = array_slice($data['comments'], -200);
        return $comment;
    }, true);
    sendJson(['comment' => $comment]);
}

if ($api === 'control') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Allow: POST');
        sendJson(['error' => 'Method not allowed.'], 405);
    }
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $input['action'] ?? '';
    if (!in_array($action, ['play', 'pause', 'seek'], true)) {
        sendJson(['error' => 'Unknown playback action.'], 422);
    }
    if ($action === 'seek' && (!isset($input['position']) || !is_numeric($input['position']))) {
        sendJson(['error' => 'A valid playback position is required.'], 422);
    }

    $snapshot = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) use ($action, $input) {
        $now = microtime(true);
        $current = playbackSnapshot($data['playback'], $now);
        if ($action === 'play') {
            $data['playback'] = ['status' => 'playing', 'position' => $current['position'], 'updated_at' => $now, 'start_at' => null];
        } elseif ($action === 'pause') {
            $data['playback'] = ['status' => 'paused', 'position' => $current['position'], 'updated_at' => $now, 'start_at' => null];
        } else {
            $position = min(43200, max(0, (float) $input['position']));
            $status = $current['status'] === 'playing' ? 'playing' : ($current['status'] === 'scheduled' ? 'scheduled' : 'paused');
            $data['playback']['status'] = $status;
            $data['playback']['position'] = $position;
            $data['playback']['updated_at'] = $now;
            if ($status !== 'scheduled') {
                $data['playback']['start_at'] = null;
            }
        }
        return playbackSnapshot($data['playback'], microtime(true));
    }, true);
    sendJson($snapshot);
}

$pageSnapshot = withWatchData($databaseFile, $legacyCommentsFile, function (&$data) {
    return playbackSnapshot($data['playback'], microtime(true));
});
$showStart = (int) $pageSnapshot['start_at'];
$videoUrl = getenv('TMK_VIDEO_URL') ?: 'pic/testVideo.mp4';
$safeVideoUrl = htmlspecialchars($videoUrl, ENT_QUOTES, 'UTF-8');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#05080c">
    <meta name="description" content="Watch the TMK community movie night together and leave timestamped comments.">
    <title>Watch together — TMK Community</title>
    <link rel="stylesheet" href="style.css">
</head>
<body>
    <header class="site-header">
        <nav class="shell site-nav" aria-label="Main navigation">
            <a class="brand" href="index.php" aria-label="TMK Community home"><span class="brand-mark" aria-hidden="true">T</span><span>TMK4H</span></a>
            <div class="nav-links"><a href="index.php">Home</a><a href="#player">Watch</a><a href="#comments">Comments</a></div>
        </nav>
    </header>
    <main class="shell watch-page" data-start-time="<?= $showStart ?>" data-server-time="<?= $pageSnapshot['server_time'] ?>" data-initial-status="<?= htmlspecialchars($pageSnapshot['status'], ENT_QUOTES, 'UTF-8') ?>" data-initial-position="<?= $pageSnapshot['position'] ?>">
        <section class="watch-intro" aria-labelledby="watch-title">
            <p class="watch-kicker">TMK community · movie night</p>
            <h1 id="watch-title">Watch <span>together.</span></h1>
            <p class="watch-summary">One shared timeline for everyone in the room. Playback and comments sync through the server.</p>
            <div class="schedule-card" aria-live="polite">
                <div><span class="schedule-label" id="show-status">Next show</span><strong id="show-countdown">--:--:--</strong></div>
                <p>Daily at <strong>20:00 UTC</strong><span class="schedule-note"> · Your comments follow the movie timeline.</span></p>
            </div>
        </section>

        <section class="watch-player-section" id="player" aria-label="Movie player">
            <div class="watch-player" id="player-frame">
                <video id="movie-player" playsinline preload="metadata" poster="pic/movie.jpg" aria-label="Community movie">
                    <source src="<?= $safeVideoUrl ?>">
                    Your browser does not support video playback.
                </video>
            </div>
            <div class="shared-controls" aria-label="Shared playback controls">
                <button class="comment-submit" type="button" id="playback-toggle">Loading shared state…</button>
                <button class="comment-submit sound-toggle" type="button" id="sound-toggle">Sound off</button>
                <label class="timeline-control"><span class="visually-hidden">Seek through the shared show</span><input id="shared-timeline" type="range" min="0" max="0" value="0" disabled></label>
                <span class="timeline-time" id="timeline-time">00:00 / 00:00</span>
                <span class="sync-status" id="sync-status" role="status">Connecting…</span>
            </div>
            <p class="player-caption" id="player-caption">The same play, pause, and seek actions are shared with everyone.</p>
        </section>

        <section class="comments-section" id="comments" aria-labelledby="comments-title">

            <!-- Heading + sort -->
            <div class="comments-heading">
                <h2 id="comments-title">
                    Comments
                    <span class="comments-count" id="comments-count" aria-live="polite" aria-atomic="true">0</span>
                </h2>
                <select class="sort-select" id="sort-select" aria-label="Sort comments">
                    <option value="newest">Newest first</option>
                    <option value="top">Top reactions</option>
                </select>
            </div>

            <!-- YouTube-style compose bar -->
            <div class="comment-compose" id="comment-compose">
                <div class="compose-avatar" id="compose-avatar" aria-hidden="true">T</div>
                <div class="compose-body">
                    <textarea class="compose-textarea" id="compose-textarea"
                        placeholder="Add a comment…" maxlength="600" rows="1"
                        aria-label="Write a comment"></textarea>
                    <div class="compose-fields">
                        <label>Your name
                            <input id="compose-name" name="name" type="text" maxlength="48"
                                autocomplete="nickname" placeholder="Your name" required>
                        </label>
                        <label>Label
                            <select id="compose-label" name="label" required>
                                <option value="Scene">Scene</option>
                                <option value="Reaction">Reaction</option>
                                <option value="Question">Question</option>
                                <option value="Technical">Technical</option>
                            </select>
                        </label>
                    </div>
                    <div class="compose-actions">
                        <span class="compose-hint" id="compose-hint">Time: 00:00</span>
                        <button class="compose-cancel" type="button" id="compose-cancel">Cancel</button>
                        <button class="compose-post" type="button" id="compose-post" disabled>Comment</button>
                    </div>
                </div>
            </div>

            <!-- Filter pills -->
            <div class="comment-filters" role="group" aria-label="Filter by label">
                <button class="filter-btn active" data-filter="all">All</button>
                <button class="filter-btn" data-filter="Scene">Scene</button>
                <button class="filter-btn" data-filter="Reaction">Reaction</button>
                <button class="filter-btn" data-filter="Question">Question</button>
                <button class="filter-btn" data-filter="Technical">Technical</button>
            </div>

            <!-- Comment list -->
            <div class="comment-list" id="comment-list" aria-live="polite" aria-relevant="additions">
                <p class="empty-comments">Loading the conversation...</p>
            </div>

        </section>
    </main>
    <footer><div class="shell footer-inner"><a class="brand" href="index.php"><span class="brand-mark" aria-hidden="true">T</span><span>TMK COMMUNITY</span></a><div>© <?= date('Y') ?> TMK Community. Made for hanging out.</div><div class="footer-links"><a href="https://discord.gg/p9UBMdF6U" target="_blank" rel="noopener noreferrer">Discord ↗</a><a href="https://kick.com/tmk4h" target="_blank" rel="noopener noreferrer">Kick ↗</a></div></div></footer>
    <script>
    (() => {
        'use strict';

        /* ───────────────────────────────────────────
           DOM
        ─────────────────────────────────────────── */
        const page          = document.querySelector('.watch-page');
        const video         = document.getElementById('movie-player');
        const playButton    = document.getElementById('playback-toggle');
        const soundButton   = document.getElementById('sound-toggle');
        const slider        = document.getElementById('shared-timeline');
        const timelineTime  = document.getElementById('timeline-time');
        const syncStatus    = document.getElementById('sync-status');
        const countdown     = document.getElementById('show-countdown');
        const showStatus    = document.getElementById('show-status');

        // Comment compose
        const composeWrap   = document.getElementById('comment-compose');
        const composeAvatar = document.getElementById('compose-avatar');
        const composeTa     = document.getElementById('compose-textarea');
        const composeName   = document.getElementById('compose-name');
        const composeLabel  = document.getElementById('compose-label');
        const composePost   = document.getElementById('compose-post');
        const composeCancel = document.getElementById('compose-cancel');
        const composeHint   = document.getElementById('compose-hint');
        const sortSelect    = document.getElementById('sort-select');
        const countBadge    = document.getElementById('comments-count');
        const list          = document.getElementById('comment-list');

        /* ───────────────────────────────────────────
           Constants
        ─────────────────────────────────────────── */
        const NAME_KEY    = 'tmk-watch-name-v1';
        const VISITOR_KEY = 'tmk-watch-visitor-v1';
        const REACTIONS   = ['👍', '❤️', '😂'];

        // Avatar palette — deterministic from first letter
        const AV_COLORS = ['#1a3a5c','#2d1a4a','#1a3a2a','#3a2a0a','#3a1a1a','#1a2a3a','#2a1a3a','#0a2a2a'];
        const avatarColor = (name) => AV_COLORS[(name.charCodeAt(0) || 0) % AV_COLORS.length];
        const avatarLetter = (name) => (name || '?').trim().charAt(0).toUpperCase();

        /* ───────────────────────────────────────────
           State
        ─────────────────────────────────────────── */
        let visitorId;
        let savedName      = '';
        let allComments    = [];
        let activeFilter   = 'all';
        let sortOrder      = 'newest';   // 'newest' | 'top'
        let openReplyFor   = null;       // comment id whose inline reply compose is open
        let expandedReplies = new Set(); // comment ids whose reply lists are expanded
        let partyEnded     = false;

        /* Playback state */
        let latestState = {
            status:      page.dataset.initialStatus,
            position:    Number(page.dataset.initialPosition),
            start_at:    Number(page.dataset.startTime),
            server_time: Number(page.dataset.serverTime),
        };
        let serverOffset    = latestState.server_time - Date.now();
        let isScrubbing     = false;
        let stateActive     = false;
        let hasAligned      = false;
        let lastPlayAttempt = 0;
        let pollDelay       = 1000;
        let pollTimer       = null;
        let commentsFetching = false;
        let commentsPollTimer = null;

        /* ───────────────────────────────────────────
           Init storage
        ─────────────────────────────────────────── */
        video.muted = true;
        try {
            savedName = localStorage.getItem(NAME_KEY) || '';
            composeName.value = savedName;
            if (savedName) {
                composeAvatar.textContent = avatarLetter(savedName);
                composeAvatar.style.setProperty('--av-bg', avatarColor(savedName));
            }
            visitorId = localStorage.getItem(VISITOR_KEY);
            if (!visitorId || !/^[a-zA-Z0-9-]{16,64}$/.test(visitorId)) {
                visitorId = (typeof crypto !== 'undefined' && crypto.randomUUID)
                    ? crypto.randomUUID()
                    : `g-${Date.now()}-${Math.random().toString(36).slice(2)}`;
                localStorage.setItem(VISITOR_KEY, visitorId);
            }
        } catch {
            visitorId = `g-${Date.now()}-${Math.random().toString(36).slice(2)}`;
        }
        const saveName = (n) => { try { localStorage.setItem(NAME_KEY, n); } catch {} };

        /* ───────────────────────────────────────────
           Utilities
        ─────────────────────────────────────────── */
        const fmt = (s) => {
            const n = Math.max(0, Math.floor(Number(s) || 0));
            const h = Math.floor(n / 3600), m = Math.floor((n % 3600) / 60), r = n % 60;
            return h > 0
                ? `${String(h).padStart(2,'0')}:${String(m).padStart(2,'0')}:${String(r).padStart(2,'0')}`
                : `${String(m).padStart(2,'0')}:${String(r).padStart(2,'0')}`;
        };

        const tcToSec = (tc) => {
            const p = tc.split(':').map(Number);
            return p.length === 3 ? p[0]*3600+p[1]*60+p[2] : (p[0]||0)*60+(p[1]||0);
        };

        const currentPosition = () => {
            const elapsed = latestState.status === 'playing'
                ? Math.max(0, (Date.now() + serverOffset - latestState.server_time) / 1000) : 0;
            return Math.max(0, latestState.position + elapsed);
        };

        const totalReactions = (comment) =>
            REACTIONS.reduce((s, e) => s + (comment.reactions?.[e]?.length || 0), 0);

        /* ───────────────────────────────────────────
           API
        ─────────────────────────────────────────── */
        const apiReq = async (url, opts = {}) => {
            const t0 = Date.now();
            let res;
            try { res = await fetch(url, { cache: 'no-store', ...opts }); }
            catch { throw new Error('Network error.'); }
            const data = await res.json().catch(() => { throw new Error('Bad server response.'); });
            if (!res.ok) throw new Error(data.error || 'Request failed.');
            if (data.server_time) serverOffset = data.server_time - (t0 + Date.now()) / 2;
            return data;
        };

        const postCmt = (payload) => apiReq('watch.php?api=comments', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...payload, visitorId }),
        });

        /* ───────────────────────────────────────────
           Playback
        ─────────────────────────────────────────── */
        const updateReadout = () => {
            const pos = currentPosition();
            const dur = Number.isFinite(video.duration) ? video.duration : 0;
            timelineTime.textContent = `${fmt(pos)} / ${dur ? fmt(dur) : '--:--'}`;
            composeHint.textContent  = `Time: ${fmt(pos)}`;
        };

        const applyState = (state) => {
            latestState = state;
            const exp = currentPosition(), ready = video.readyState >= 1;
            if (state.status === 'playing') {
                showStatus.textContent = 'Show is live';
                countdown.textContent  = `LIVE · ${fmt(exp)}`;
                playButton.textContent = 'Pause for everyone';
                if (ready) {
                    if (!hasAligned || Math.abs(video.currentTime - exp) > 2.5) {
                        video.currentTime = Math.min(exp, video.duration || exp);
                        hasAligned = true;
                    }
                    if (video.playbackRate !== 1) video.playbackRate = 1;
                    if (video.paused && Date.now() - lastPlayAttempt > 4000) {
                        lastPlayAttempt = Date.now();
                        video.play().catch(() => { syncStatus.textContent = 'Tap play for audio'; });
                    }
                }
                syncStatus.textContent = 'Synced · playing';
            } else if (state.status === 'paused') {
                showStatus.textContent = 'Paused';
                countdown.textContent  = `PAUSED · ${fmt(exp)}`;
                playButton.textContent = 'Play for everyone';
                if (!video.paused) video.pause();
                if (video.playbackRate !== 1) video.playbackRate = 1;
                if (ready && Math.abs(video.currentTime - exp) > 0.25)
                    video.currentTime = Math.min(exp, video.duration || exp);
                hasAligned = true;
                syncStatus.textContent = 'Synced · paused';
            } else {
                showStatus.textContent = 'Next show';
                countdown.textContent  = fmt(Math.max(0, state.start_at - (Date.now() + serverOffset) / 1000));
                playButton.textContent = 'Start for everyone';
                if (!video.paused) video.pause();
                if (video.playbackRate !== 1) video.playbackRate = 1;
                if (ready && Math.abs(video.currentTime - exp) > 0.25)
                    video.currentTime = Math.min(exp, video.duration || exp);
                hasAligned = false;
                syncStatus.textContent = 'Waiting for start';
            }
            if (Number.isFinite(video.duration) && video.duration > 0) {
                slider.max = String(video.duration);
                slider.disabled = false;
                if (!isScrubbing) slider.value = String(Math.min(exp, video.duration));
            }
            updateReadout();
        };

        const schedulePoll = (d) => { clearTimeout(pollTimer); pollTimer = setTimeout(refreshState, d); };
        const refreshState = async () => {
            if (stateActive || partyEnded) return;
            stateActive = true;
            try {
                applyState(await apiReq('watch.php?api=state'));
                pollDelay = document.hidden ? 8000 : 1000;
            } catch {
                syncStatus.textContent = 'Reconnecting…';
                pollDelay = Math.min(pollDelay * 2, 30000);
            } finally { stateActive = false; schedulePoll(pollDelay); }
        };

        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) { pollDelay = 1000; schedulePoll(0); }
        });

        const sendControl = async (action, position) => {
            playButton.disabled = true;
            if (action !== 'pause') hasAligned = false;
            try {
                applyState(await apiReq('watch.php?api=control', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action, position }),
                }));
            } catch (e) { syncStatus.textContent = e.message; }
            finally { playButton.disabled = false; }
        };

        playButton.addEventListener('click', () => sendControl(latestState.status === 'playing' ? 'pause' : 'play'));
        soundButton.addEventListener('click', () => {
            video.muted = !video.muted;
            soundButton.textContent = video.muted ? 'Sound off' : 'Sound on';
            if (!video.muted && latestState.status === 'playing' && video.paused) video.play().catch(()=>{});
        });
        soundButton.textContent = 'Sound off';
        slider.addEventListener('input', () => { isScrubbing = true; timelineTime.textContent = `${fmt(Number(slider.value))} / ${fmt(video.duration)}`; });
        slider.addEventListener('change', () => { isScrubbing = false; sendControl('seek', Number(slider.value)); });
        video.addEventListener('loadedmetadata', () => applyState(latestState));
        video.addEventListener('ended', () => { sendControl('pause', video.duration || latestState.position); showPartyEnd(); });

        /* ───────────────────────────────────────────
           End-of-party overlay
        ─────────────────────────────────────────── */
        const showPartyEnd = () => {
            if (partyEnded) return;
            partyEnded = true;
            clearTimeout(pollTimer);
            const ov = document.createElement('div');
            ov.className = 'party-overlay';
            ov.setAttribute('role','dialog'); ov.setAttribute('aria-modal','true'); ov.setAttribute('aria-labelledby','party-title');
            ov.innerHTML = `<div class="party-card">
                <span class="party-emoji" aria-hidden="true">🎬</span>
                <h2 id="party-title">That's a wrap!</h2>
                <p>The film has ended. Hope you enjoyed the watch party. What would you like to do?</p>
                <div class="party-actions">
                    <button class="party-btn party-btn-primary" id="party-replay">Watch again</button>
                    <button class="party-btn party-btn-secondary" id="party-comments">Read comments</button>
                </div>
                <div class="party-offline">
                    <p>Or hang out somewhere else:</p>
                    <div class="party-offline-links">
                        <a class="party-offline-link" href="index.php">🏠 Home</a>
                        <a class="party-offline-link" href="https://discord.gg/p9UBMdF6U" target="_blank" rel="noopener noreferrer">💬 Discord</a>
                        <a class="party-offline-link" href="https://kick.com/tmk4h" target="_blank" rel="noopener noreferrer">📺 Kick</a>
                        <a class="party-offline-link" href="https://www.youtube.com/@tmk4h" target="_blank" rel="noopener noreferrer">▶ YouTube</a>
                    </div>
                </div>
            </div>`;
            document.body.appendChild(ov);
            document.getElementById('party-replay').addEventListener('click', () => {
                partyEnded = false; ov.remove();
                sendControl('seek', 0).then(() => sendControl('play'));
                pollDelay = 1000; schedulePoll(500);
            });
            document.getElementById('party-comments').addEventListener('click', () => {
                ov.remove(); document.getElementById('comments').scrollIntoView({ behavior: 'smooth' });
            });
            ov.addEventListener('click', (e) => { if (e.target === ov) ov.remove(); });
        };

        /* ───────────────────────────────────────────
           Compose bar behaviour
        ─────────────────────────────────────────── */
        const autoResizeTa = (ta) => {
            ta.style.height = 'auto';
            ta.style.height = ta.scrollHeight + 'px';
        };

        composeTa.addEventListener('focus', () => {
            composeWrap.classList.add('active');
        });
        composeTa.addEventListener('input', () => {
            autoResizeTa(composeTa);
            composePost.disabled = !composeTa.value.trim();
        });

        composeName.addEventListener('input', () => {
            savedName = composeName.value.trim();
            saveName(composeName.value);
            composeAvatar.textContent = avatarLetter(savedName || 'T');
            composeAvatar.style.setProperty('--av-bg', avatarColor(savedName || '?'));
        });

        composeCancel.addEventListener('click', () => {
            composeTa.value = '';
            composePost.disabled = true;
            composeWrap.classList.remove('active');
            autoResizeTa(composeTa);
        });

        composePost.addEventListener('click', async () => {
            const name    = composeName.value.trim();
            const message = composeTa.value.trim();
            const label   = composeLabel.value;
            if (!name)    { composeName.focus(); return; }
            if (!message) { composeTa.focus(); return; }

            composePost.disabled  = true;
            composePost.textContent = 'Posting…';
            composeWrap.classList.add('compose-posting');

            try {
                saveName(name);
                const result = await postCmt({ action: 'comment', name, label, message });
                if (result.comment) {
                    allComments.push(result.comment);
                    renderComments(result.comment.id);
                }
                composeTa.value = '';
                autoResizeTa(composeTa);
                composeWrap.classList.remove('active', 'compose-posting');
                composePost.textContent = 'Comment';
                loadComments(true); // sync authoritative list
            } catch (err) {
                composeWrap.classList.remove('compose-posting');
                composePost.disabled  = false;
                composePost.textContent = 'Comment';
                // Show inline error
                const errEl = composeWrap.querySelector('.compose-err') || document.createElement('p');
                errEl.className = 'compose-err';
                errEl.style.cssText = 'color:#f87171;font-size:12px;margin:6px 0 0';
                errEl.textContent = err.message;
                if (!composeWrap.querySelector('.compose-err')) composeWrap.querySelector('.compose-body').appendChild(errEl);
                setTimeout(() => errEl.remove(), 3000);
            }
        });

        /* ───────────────────────────────────────────
           Filter + sort
        ─────────────────────────────────────────── */
        document.querySelectorAll('.filter-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                activeFilter = btn.dataset.filter || 'all';
                document.querySelectorAll('.filter-btn').forEach(b => b.classList.toggle('active', b === btn));
                renderComments();
            });
        });

        sortSelect.addEventListener('change', () => {
            sortOrder = sortSelect.value;
            renderComments();
        });

        /* ───────────────────────────────────────────
           Build a reply node element
        ─────────────────────────────────────────── */
        const makeReplyNode = (reply, parentComment, isNew = false) => {
            const node = document.createElement('div');
            node.className = 'reply-node' + (isNew ? ' reply-new' : '');
            node.dataset.id = reply.id;

            const av = document.createElement('div');
            av.className = 'reply-avatar';
            av.textContent = avatarLetter(reply.name);
            av.style.setProperty('--av-bg', avatarColor(reply.name));

            const body = document.createElement('div');
            body.className = 'reply-body';

            const hdr = document.createElement('div');
            hdr.className = 'reply-header';
            const rName = document.createElement('span');
            rName.className = 'reply-name';
            rName.textContent = reply.name;
            const rTc = document.createElement('span');
            rTc.className = 'reply-timecode';
            rTc.textContent = reply.timecode;
            rTc.title = 'Seek to this moment';
            rTc.addEventListener('click', () => sendControl('seek', tcToSec(reply.timecode)));
            hdr.append(rName, rTc);

            const rMsg = document.createElement('p');
            rMsg.className = 'reply-message';
            rMsg.textContent = reply.message;

            /* reaction row on replies */
            const rActions = document.createElement('div');
            rActions.className = 'reply-actions';
            REACTIONS.forEach(emoji => {
                const reactors = Array.isArray(reply.reactions?.[emoji]) ? reply.reactions[emoji] : [];
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'node-reaction';
                btn.setAttribute('aria-pressed', String(reactors.includes(visitorId)));
                btn.setAttribute('aria-label', `${emoji} ${reactors.length}`);
                btn.innerHTML = `<span>${emoji}</span><span class="rc">${reactors.length || ''}</span>`;
                btn.addEventListener('click', async () => {
                    const active = btn.getAttribute('aria-pressed') === 'true';
                    const rc = btn.querySelector('.rc');
                    const cur = parseInt(rc.textContent || '0', 10) || 0;
                    btn.setAttribute('aria-pressed', String(!active));
                    rc.textContent = active ? (cur > 1 ? cur - 1 : '') : cur + 1;
                    btn.classList.add('reaction-pop');
                    btn.addEventListener('animationend', () => btn.classList.remove('reaction-pop'), { once: true });
                    btn.disabled = true;
                    try { await postCmt({ action: 'reaction', commentId: reply.id, reaction: emoji }); }
                    catch { btn.setAttribute('aria-pressed', String(active)); rc.textContent = cur || ''; }
                    finally { btn.disabled = false; }
                });
                rActions.append(btn);
            });

            body.append(hdr, rMsg, rActions);
            node.append(av, body);
            return node;
        };

        /* ───────────────────────────────────────────
           Build inline reply compose form
        ─────────────────────────────────────────── */
        const makeInlineReplyForm = (comment, container) => {
            const wrap = document.createElement('div');
            wrap.className = 'inline-reply-compose active';
            wrap.dataset.replyFor = comment.id;

            const av = document.createElement('div');
            av.className = 'compose-avatar';
            av.style.width = av.style.height = '28px';
            av.style.fontSize = '12px';
            av.textContent = avatarLetter(savedName || '?');
            av.style.setProperty('--av-bg', avatarColor(savedName || '?'));

            const body = document.createElement('div');
            body.className = 'compose-body';

            const ta = document.createElement('textarea');
            ta.className = 'compose-textarea';
            ta.placeholder = `Reply to ${comment.name}…`;
            ta.maxLength = 600;
            ta.rows = 1;
            ta.setAttribute('aria-label', 'Reply');

            const nameIn = document.createElement('input');
            nameIn.className = 'compose-fields';  // reuse field styling
            nameIn.style.cssText = 'display:block;width:100%;margin-top:8px;min-height:34px;padding:0 10px;border:1px solid var(--line);border-radius:8px;background:var(--panel);color:var(--text);font:inherit;font-size:13px;outline:none;transition:border-color .15s';
            nameIn.placeholder = 'Your name';
            nameIn.maxLength = 48;
            nameIn.value = savedName;
            nameIn.setAttribute('aria-label', 'Name for reply');

            const actions = document.createElement('div');
            actions.className = 'compose-actions';
            actions.style.display = 'flex';

            const status = document.createElement('span');
            status.style.cssText = 'margin-right:auto;font-size:11px;color:var(--muted)';

            const cancel = document.createElement('button');
            cancel.type = 'button';
            cancel.className = 'compose-cancel';
            cancel.textContent = 'Cancel';
            cancel.addEventListener('click', () => {
                openReplyFor = null;
                container.querySelector('.inline-reply-compose')?.remove();
            });

            const post = document.createElement('button');
            post.type = 'button';
            post.className = 'compose-post';
            post.textContent = 'Reply';
            post.disabled = true;

            ta.addEventListener('input', () => {
                autoResizeTa(ta);
                post.disabled = !ta.value.trim();
            });
            nameIn.addEventListener('input', () => {
                savedName = nameIn.value.trim();
                saveName(nameIn.value);
            });

            post.addEventListener('click', async () => {
                const name    = nameIn.value.trim();
                const message = ta.value.trim();
                if (!name) { nameIn.focus(); return; }
                if (!message) { ta.focus(); return; }
                post.disabled = true;
                post.textContent = 'Posting…';
                status.textContent = '';
                try {
                    const result = await postCmt({ action: 'reply', commentId: comment.id, name, message });
                    saveName(name);

                    // Patch allComments immediately so the reply is visible right now,
                    // before the next server poll arrives.
                    if (result.reply) {
                        const parentIdx = allComments.findIndex(c => c.id === comment.id);
                        if (parentIdx !== -1) {
                            const parent = allComments[parentIdx];
                            const replies = Array.isArray(parent.replies) ? parent.replies : [];
                            allComments[parentIdx] = {
                                ...parent,
                                replies: [...replies, result.reply],
                            };
                        }
                    }

                    openReplyFor = null;
                    expandedReplies.add(comment.id); // keep the reply list open
                    renderComments('reply:' + comment.id); // force full rebuild
                } catch (err) {
                    status.textContent = err.message;
                    post.disabled = false;
                    post.textContent = 'Reply';
                }
            });

            actions.append(status, cancel, post);
            body.append(ta, nameIn, actions);
            wrap.append(av, body);
            return wrap;
        };

        /* ───────────────────────────────────────────
           Build a top-level comment node element
        ─────────────────────────────────────────── */
        const makeCommentNode = (comment, isNew = false) => {
            const node = document.createElement('article');
            node.className = 'comment-node' + (isNew ? ' node-new' : '');
            node.dataset.id    = comment.id;
            node.dataset.label = comment.label || '';

            /* Avatar */
            const av = document.createElement('div');
            av.className = 'node-avatar';
            av.textContent = avatarLetter(comment.name);
            av.style.setProperty('--av-bg', avatarColor(comment.name));

            /* Body */
            const body = document.createElement('div');
            body.className = 'node-body';

            /* Header: name · timecode · label */
            const hdr = document.createElement('div');
            hdr.className = 'node-header';

            const name = document.createElement('span');
            name.className = 'node-name';
            name.textContent = comment.name;

            const tc = document.createElement('span');
            tc.className = 'node-timecode';
            tc.textContent = `@ ${comment.timecode}`;
            tc.title = 'Seek to this moment';
            tc.addEventListener('click', () => sendControl('seek', tcToSec(comment.timecode)));

            const lbl = document.createElement('span');
            lbl.className = 'node-label';
            lbl.dataset.label = comment.label || '';
            lbl.textContent = comment.label || '';

            hdr.append(name, tc, lbl);

            /* Message */
            const msg = document.createElement('p');
            msg.className = 'node-message';
            msg.textContent = comment.message;

            /* Action bar */
            const actions = document.createElement('div');
            actions.className = 'node-actions';

            /* Reactions */
            REACTIONS.forEach(emoji => {
                const reactors = Array.isArray(comment.reactions?.[emoji]) ? comment.reactions[emoji] : [];
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'node-reaction';
                btn.setAttribute('aria-pressed', String(reactors.includes(visitorId)));
                btn.setAttribute('aria-label', `${emoji} ${reactors.length}`);
                btn.innerHTML = `<span>${emoji}</span><span class="rc">${reactors.length || ''}</span>`;
                btn.addEventListener('click', async () => {
                    const active = btn.getAttribute('aria-pressed') === 'true';
                    const rc = btn.querySelector('.rc');
                    const cur = parseInt(rc.textContent || '0', 10) || 0;
                    btn.setAttribute('aria-pressed', String(!active));
                    rc.textContent = active ? (cur > 1 ? cur - 1 : '') : cur + 1;
                    btn.classList.add('reaction-pop');
                    btn.addEventListener('animationend', () => btn.classList.remove('reaction-pop'), { once: true });
                    btn.disabled = true;
                    try {
                        await postCmt({ action: 'reaction', commentId: comment.id, reaction: emoji });
                        if (!openReplyFor) loadComments(true);
                    } catch {
                        btn.setAttribute('aria-pressed', String(active));
                        rc.textContent = cur || '';
                    } finally { btn.disabled = false; }
                });
                actions.append(btn);
            });

            /* Reply button */
            const replyBtn = document.createElement('button');
            replyBtn.type = 'button';
            replyBtn.className = 'node-reply-btn';
            replyBtn.textContent = 'Reply';
            replyBtn.addEventListener('click', () => {
                openReplyFor = openReplyFor === comment.id ? null : comment.id;
                // ensure replies section exists and is expanded
                if (openReplyFor) expandedReplies.add(comment.id);
                renderComments();
                requestAnimationFrame(() => {
                    const ta = list.querySelector(`[data-reply-for="${comment.id}"] textarea`);
                    if (ta) { ta.focus(); autoResizeTa(ta); }
                });
            });
            actions.append(replyBtn);

            body.append(hdr, msg, actions);

            /* Replies section */
            const replies = Array.isArray(comment.replies) ? comment.replies : [];
            if (replies.length > 0 || openReplyFor === comment.id) {
                const repliesWrap = document.createElement('div');
                repliesWrap.className = 'node-replies';

                if (replies.length > 0) {
                    const toggle = document.createElement('button');
                    toggle.type = 'button';
                    toggle.className = 'replies-toggle';
                    const isExpanded = expandedReplies.has(comment.id);
                    toggle.setAttribute('aria-expanded', String(isExpanded));
                    toggle.innerHTML = `<span class="toggle-arrow" aria-hidden="true">▾</span> ${replies.length} ${replies.length === 1 ? 'reply' : 'replies'}`;
                    toggle.addEventListener('click', () => {
                        if (expandedReplies.has(comment.id)) {
                            expandedReplies.delete(comment.id);
                        } else {
                            expandedReplies.add(comment.id);
                        }
                        renderComments();
                    });
                    repliesWrap.append(toggle);

                    if (expandedReplies.has(comment.id)) {
                        const rList = document.createElement('div');
                        rList.className = 'replies-list';
                        replies.forEach(r => rList.append(makeReplyNode(r, comment)));
                        repliesWrap.append(rList);
                    }
                }

                /* Inline reply compose */
                if (openReplyFor === comment.id) {
                    repliesWrap.append(makeInlineReplyForm(comment, repliesWrap));
                }

                body.append(repliesWrap);
            }

            node.append(av, body);
            return node;
        };

        /* ───────────────────────────────────────────
           Render comments list
        ─────────────────────────────────────────── */
        const renderComments = (newId = null) => {
            /* filter */
            let visible = activeFilter === 'all'
                ? allComments.slice()
                : allComments.filter(c => c.label === activeFilter);

            /* sort */
            if (sortOrder === 'top') {
                visible.sort((a, b) => totalReactions(b) - totalReactions(a));
            } else {
                visible.reverse(); // newest first (array is oldest-first from server)
            }

            /* badge */
            if (countBadge) countBadge.textContent = String(allComments.length);

            if (!visible.length) {
                list.innerHTML = `<p class="empty-comments">${
                    allComments.length ? 'No comments match this filter.' : 'No comments yet. Be the first!'
                }</p>`;
                return;
            }

            /* Smart update: only patch reaction counts in-place when nothing structural changed.
               Bypass when: a reply was just posted, a compose form is open, or order changed. */
            const existingIds  = Array.from(list.querySelectorAll('.comment-node')).map(e => e.dataset.id);
            const newIds       = visible.map(c => c.id);
            const sameOrder    = existingIds.join() === newIds.join();
            const replyChanged = typeof newId === 'string' && newId.startsWith('reply:');

            if (sameOrder && !newId && !openReplyFor && !replyChanged) {
                /* Only reaction counts changed — patch without rebuilding the DOM */
                visible.forEach(comment => {
                    const article = list.querySelector(`.comment-node[data-id="${comment.id}"]`);
                    if (!article) return;
                    REACTIONS.forEach(emoji => {
                        const reactors = Array.isArray(comment.reactions?.[emoji]) ? comment.reactions[emoji] : [];
                        const btn = article.querySelector(`.node-reaction[aria-label^="${emoji}"]`);
                        if (!btn || btn.disabled) return;
                        btn.setAttribute('aria-pressed', String(reactors.includes(visitorId)));
                        btn.setAttribute('aria-label', `${emoji} ${reactors.length}`);
                        const rc = btn.querySelector('.rc');
                        if (rc) rc.textContent = reactors.length || '';
                    });
                    const replies = Array.isArray(comment.replies) ? comment.replies : [];
                    const toggle  = article.querySelector('.replies-toggle');
                    if (toggle) {
                        toggle.innerHTML = `<span class="toggle-arrow" aria-hidden="true">▾</span> ${replies.length} ${replies.length === 1 ? 'reply' : 'replies'}`;
                        toggle.setAttribute('aria-expanded', String(expandedReplies.has(comment.id)));
                    }
                });
                return;
            }

            /* Full rebuild */
            const highlightParent = replyChanged ? newId.slice('reply:'.length) : null;
            const frag = document.createDocumentFragment();
            visible.forEach(comment => {
                const isNew = comment.id === newId || comment.id === highlightParent;
                frag.append(makeCommentNode(comment, isNew ? comment.id : null));
            });
            list.replaceChildren(frag);
        };

        /* ───────────────────────────────────────────
           Load comments from server
        ─────────────────────────────────────────── */
        const loadComments = async (force = false) => {
            if (!force && openReplyFor) return;
            if (commentsFetching) return;
            commentsFetching = true;
            try {
                const data = await apiReq('watch.php?api=comments');
                allComments = Array.isArray(data.comments) ? data.comments : [];
                renderComments();
            } catch { /* keep last known */ }
            finally { commentsFetching = false; }
        };

        const scheduleCommentPoll = () => {
            clearTimeout(commentsPollTimer);
            commentsPollTimer = setTimeout(async () => {
                await loadComments();
                scheduleCommentPoll();
            }, document.hidden ? 15000 : 5000);
        };

        /* ───────────────────────────────────────────
           Boot
        ─────────────────────────────────────────── */
        refreshState();
        loadComments();
        scheduleCommentPoll();
        setInterval(updateReadout, 250);

    })();
    </script>
</body>
</html>