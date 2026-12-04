<?php
declare(strict_types=1);
session_start();

/*
 * THE UX HEIST — PHP + MySQL starter application
 * Configure database credentials below or through environment variables.
 */
$dbHost = getenv('DB_HOST') ?: 'localhost';
$dbName = getenv('DB_NAME') ?: 'ux_heist';
$dbUser = getenv('DB_USER') ?: 'root';
$dbPass = getenv('DB_PASS') ?: '';

try {
    $pdo = new PDO(
        "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4",
        $dbUser,
        $dbPass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo '<!doctype html><meta charset="utf-8"><title>Database setup</title><link rel="stylesheet" href="assets/style.css">';
    echo '<main class="setup"><div class="panel"><p class="eyebrow">THE UX HEIST / SETUP</p><h1>Database connection needed</h1>';
    echo '<p>Import <code>database.sql</code> into phpMyAdmin, then check the database settings at the top of <code>index.php</code>.</p>';
    echo '<p class="muted">Technical detail: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</p></div></main>';
    exit;
}

function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function logged_in(): bool { return isset($_SESSION['user_id']); }
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf'] ?? '';
        if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
            http_response_code(403); exit('Invalid security token. Refresh the page and try again.');
        }
    }
}
function current_user(PDO $pdo): ?array {
    if (!logged_in()) return null;
    $q = $pdo->prepare('SELECT id, username, email, xp, chips, level FROM users WHERE id = ?');
    $q->execute([$_SESSION['user_id']]);
    $u = $q->fetch();
    if (!$u) { session_destroy(); return null; }
    return $u;
}
function award(PDO $pdo, int $uid, string $key, int $xp, int $chips, string $description): bool {
    $pdo->beginTransaction();
    try {
        $q = $pdo->prepare('INSERT INTO reward_events (user_id, event_key, description, xp, chips) VALUES (?, ?, ?, ?, ?)');
        $q->execute([$uid, $key, $description, $xp, $chips]);
        $q = $pdo->prepare('UPDATE users SET xp = xp + ?, chips = chips + ?, level = FLOOR((xp + ?) / 250) + 1 WHERE id = ?');
        $q->execute([$xp, $chips, $xp, $uid]);
        $pdo->commit();
        return true;
    } catch (PDOException $e) {
        $pdo->rollBack();
        if ((string)$e->getCode() === '23000') return false;
        throw $e;
    }
}
function mission_data(): array {
    return [
        1 => ['THE BLIND SPOT','Visual accessibility','Find the visual barrier: the pale text on the pale button is difficult to read. Choose the best repair.','Increase text/background contrast and keep the label clear.','Contrast, readable text, visual hierarchy',120,35],
        2 => ['GHOST NAVIGATION','Keyboard accessibility','A user cannot use a mouse. Which key moves focus to the next interactive control?','Tab moves forward through focusable controls; Shift+Tab moves backward.','Keyboard access, focus visibility, no keyboard traps',130,40],
        3 => ['THE MIND TRAP','Cognitive accessibility','The instruction says: “Initiate the procedural transaction.” Choose a clearer version.','“Start the process.” Short, familiar words are easier to understand.','Plain language, predictable navigation, clear errors',120,35],
        4 => ['THE BROKEN SYSTEM','Interaction accessibility','A form field has no visible label. What is the best repair?','Add a persistent label programmatically associated with the input.','Labels, helpful validation, touch target size',140,45],
        5 => ['THE FINAL VAULT','Inclusive design','A final page must work for keyboard, screen-reader and low-vision users. What is the best approach?','Use semantic HTML, accessible names, visible focus, sufficient contrast and test with people.','Combining accessibility practices and testing',200,80],
    ];
}

verify_csrf();
$notice = '';
$error = '';
$action = $_POST['action'] ?? '';

if ($action === 'register') {
    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    if (mb_strlen($username) < 3 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
        $error = 'Use a username of at least 3 characters, a valid email and a password of at least 8 characters.';
    } else {
        try {
            $q = $pdo->prepare('INSERT INTO users (username,email,password_hash) VALUES (?,?,?)');
            $q->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
            $_SESSION['user_id'] = (int)$pdo->lastInsertId();
            $notice = 'Welcome to the crew. Your first mission is ready.';
        } catch (PDOException $e) { $error = 'That username or email is already registered.'; }
    }
}
if ($action === 'login') {
    $q = $pdo->prepare('SELECT id,password_hash FROM users WHERE email = ?');
    $q->execute([trim($_POST['email'] ?? '')]);
    $row = $q->fetch();
    if ($row && password_verify($_POST['password'] ?? '', $row['password_hash'])) {
        session_regenerate_id(true); $_SESSION['user_id'] = (int)$row['id']; $notice = 'Access granted. Welcome back.';
    } else $error = 'Email or password is incorrect.';
}
if ($action === 'logout') { session_destroy(); header('Location: index.php'); exit; }

$user = current_user($pdo);

if ($user && $action === 'complete_mission') {
    $mid = (int)($_POST['mission_id'] ?? 0);
    $answer = trim($_POST['answer'] ?? '');
    $missions = mission_data();
    if (!isset($missions[$mid])) $error = 'Unknown mission.';
    else {
        $correct = [
            1 => ['contrast','increase contrast','text/background contrast'],
            2 => ['tab','shift+tab','shift tab'],
            3 => ['start the process','start process'],
            4 => ['label','visible label','associated label'],
            5 => ['semantic','semantic html','visible focus']
        ];
        $normalized = mb_strtolower($answer);
        $isCorrect = false;
        foreach ($correct[$mid] as $needle) if (str_contains($normalized, $needle)) $isCorrect = true;
        if (!$isCorrect) $error = 'Not quite. Read GHOST’s hint and try again — there is no penalty.';
        else {
            $m = $missions[$mid];
            $key = 'mission_' . $mid;
            $ok = award($pdo, (int)$user['id'], $key, $m[5], $m[6], 'Completed ' . $m[0]);
            if ($ok) {
                $q = $pdo->prepare('INSERT INTO mission_completions (user_id, mission_id) VALUES (?,?)');
                $q->execute([$user['id'], $mid]);
                $notice = 'MISSION CLEARED — +' . $m[5] . ' XP and +' . $m[6] . ' Hacker Chips.';
            } else $notice = 'This mission is already in your completed log. Your rewards are safe.';
        }
    }
}
if ($user && $action === 'bluff_answer') {
    $choice = $_POST['choice'] ?? '';
    if ($choice === 'A') {
        $ok = award($pdo, (int)$user['id'], 'bluff_contrast_01', 50, 15, 'Solved Bluff Card: Contrast Master');
        $notice = $ok ? 'Correct read. +50 XP and +15 Hacker Chips.' : 'You already collected this card reward.';
    } else $error = 'The AI bluff worked this time. The best fix is to increase contrast, not shrink text or remove the label.';
}
if ($user && $action === 'roulette') {
    $prizes = [
        ['Visual challenge', 25, 8], ['Keyboard challenge', 30, 10],
        ['Cognitive challenge', 25, 8], ['Interaction challenge', 30, 10],
        ['Mystery challenge', 40, 12], ['Double XP practice', 50, 15]
    ];
    $prize = $prizes[random_int(0, count($prizes)-1)];
    $_SESSION['roulette_result'] = $prize;
    $notice = 'Roulette selected: ' . $prize[0] . '. Complete a mission to earn its learning reward.';
}
if ($user && $action === 'save_preferences') {
    $prefs = [
        'large_text' => isset($_POST['large_text']) ? 1 : 0,
        'high_contrast' => isset($_POST['high_contrast']) ? 1 : 0,
        'reduced_motion' => isset($_POST['reduced_motion']) ? 1 : 0,
        'dyslexia_font' => isset($_POST['dyslexia_font']) ? 1 : 0
    ];
    $q = $pdo->prepare('INSERT INTO user_preferences (user_id,large_text,high_contrast,reduced_motion,dyslexia_font) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE large_text=VALUES(large_text), high_contrast=VALUES(high_contrast), reduced_motion=VALUES(reduced_motion), dyslexia_font=VALUES(dyslexia_font)');
    $q->execute([$user['id'], ...array_values($prefs)]);
    $notice = 'Accessibility preferences saved.';
}

$user = current_user($pdo);
$page = $_GET['page'] ?? 'dashboard';
$allowed = ['dashboard','missions','roulette','ghost','bluff','scanner','rewards','accessibility'];
if (!in_array($page, $allowed, true)) $page = 'dashboard';
$completions = [];
$preferences = ['large_text'=>0,'high_contrast'=>0,'reduced_motion'=>0,'dyslexia_font'=>0];
$history = [];
if ($user) {
    $q = $pdo->prepare('SELECT mission_id FROM mission_completions WHERE user_id=?'); $q->execute([$user['id']]);
    $completions = array_map('intval', array_column($q->fetchAll(), 'mission_id'));
    $q = $pdo->prepare('SELECT * FROM user_preferences WHERE user_id=?'); $q->execute([$user['id']]);
    $preferences = $q->fetch() ?: $preferences;
    $q = $pdo->prepare('SELECT description,xp,chips,created_at FROM reward_events WHERE user_id=? ORDER BY id DESC LIMIT 8'); $q->execute([$user['id']]);
    $history = $q->fetchAll();
}
$done = count($completions);
$levelProgress = $user ? ($user['xp'] % 250) / 250 * 100 : 0;
$roulette = $_SESSION['roulette_result'] ?? null;
$bodyClass = ($preferences['large_text'] ? ' large-text' : '') . ($preferences['high_contrast'] ? ' high-contrast' : '') . ($preferences['reduced_motion'] ? ' reduced-motion' : '') . ($preferences['dyslexia_font'] ? ' dyslexia-font' : '');
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>THE UX HEIST — Break the barriers</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body class="<?=h(trim($bodyClass))?>">
<header class="topbar">
  <a class="brand" href="index.php"><span class="brand-mark">UX</span><span>THE UX <b>HEIST</b><small>INCLUSIVE WEB OPERATIONS</small></span></a>
  <div class="top-actions"><span class="status"><i></i> GHOST SYSTEM ONLINE</span>
  <?php if ($user): ?><span class="user-chip"><?=h($user['username'])?> · LVL <?= (int)$user['level'] ?></span>
  <form method="post" class="inline"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><button class="link-button" name="action" value="logout">Logout</button></form><?php endif; ?>
  </div>
</header>
<?php if ($error || $notice): ?><div class="flash-wrap"><?php if ($error): ?><div class="flash error" role="alert"><?=h($error)?></div><?php endif; ?><?php if ($notice): ?><div class="flash success" role="status"><?=h($notice)?></div><?php endif; ?></div><?php endif; ?>

<?php if (!$user): ?>
<main class="auth-layout">
 <section class="hero-copy"><p class="eyebrow">NIGHT SHIFT // 2089</p><h1>BREAK THE<br><span>BARRIERS.</span></h1>
 <p class="lead">The Gatekeeper locked millions out of the digital world. Your crew can change that — one accessible experience at a time.</p>
 <div class="hero-pills"><span>01 · INVESTIGATE</span><span>02 · REPAIR</span><span>03 · INCLUDE</span></div>
 <div class="ghost-quote">“Every barrier is a vulnerability. Every repair brings us closer to an inclusive web.” <b>— GHOST</b></div></section>
 <section class="auth-card panel"><p class="eyebrow">OPERATOR ACCESS</p><h2>Join the UX Ghosts</h2><p class="muted">Create an account or enter your existing operator profile.</p>
 <div class="tabs"><button type="button" class="tab active" data-tab="register">Create account</button><button type="button" class="tab" data-tab="login">Login</button></div>
 <form method="post" class="auth-form" id="register-form"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="register">
 <label>Operator name<input name="username" minlength="3" required placeholder="e.g. NeonGhost"></label>
 <label>Email address<input type="email" name="email" required placeholder="you@example.com"></label>
 <label>Password<input type="password" name="password" minlength="8" required placeholder="At least 8 characters"></label><button class="btn primary full">CREATE OPERATOR ID <span>↗</span></button></form>
 <form method="post" class="auth-form hidden" id="login-form"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="login">
 <label>Email address<input type="email" name="email" required></label><label>Password<input type="password" name="password" required></label><button class="btn primary full">ACCESS BASE <span>↗</span></button></form>
 <p class="tiny muted">No real-money gambling. Chips and rewards are virtual learning points only.</p></section>
</main>
<?php else: ?>
<div class="app-shell">
<aside class="sidebar"><div class="side-label">OPERATIONS</div>
<?php
$nav = ['dashboard'=>['⌂','Dashboard'],'missions'=>['◎','Missions'],'roulette'=>['◉','Risk Roulette'],'ghost'=>['✧','GHOST AI'],'bluff'=>['▤','Bluff Cards'],'scanner'=>['⌕','Access Scanner'],'rewards'=>['♜','Rewards'],'accessibility'=>['◐','Accessibility']];
foreach ($nav as $key=>$item): ?>
<a class="nav-link <?= $page===$key?'active':'' ?>" href="?page=<?=$key?>"><span><?=$item[0]?></span><?=$item[1]?><?php if($key==='missions'): ?><em><?=$done?>/5</em><?php endif; ?></a>
<?php endforeach; ?>
<div class="sidebar-bottom"><div class="ghost-mini"><span class="ghost-orb">✧</span><div><b>GHOST</b><small>AI companion · offline ready</small></div></div><p class="tiny muted">THE BIGGEST JACKPOT IS AN INTERNET ACCESSIBLE TO EVERYONE.</p></div></aside>
<main class="main-content">
<?php if ($page==='dashboard'): ?>
<div class="page-head"><div><p class="eyebrow">COMMAND CENTER / 01</p><h1>Welcome back, <?=h($user['username'])?>.</h1><p class="muted">The web needs a better kind of hacker. Ready to make your move?</p></div><span class="date-tag">SYSTEM YEAR · 2089</span></div>
<section class="hero-banner"><div><p class="eyebrow">PRIORITY TRANSMISSION // GHOST</p><h2>THE DIGITAL WORLD<br>NEEDS <span>YOU.</span></h2><p>Five zones. Real accessibility barriers. One mission: leave no user behind.</p><a class="btn primary" href="?page=missions">START THE HEIST <span>↗</span></a></div><div class="hero-emblem"><div class="orbit orbit-one"></div><div class="orbit orbit-two"></div><div class="emblem-core">UX<br><b>↗</b></div><span class="orbit-tag">ACCESS GRANTED</span></div></section>
<div class="stats-grid"><article class="stat-card"><span class="stat-icon violet">✧</span><small>EXPERIENCE</small><strong><?= (int)$user['xp'] ?> <i>XP</i></strong><div class="progress"><span style="width:<?=round($levelProgress)?>%"></span></div><small><?=round($levelProgress)?>% TO NEXT LEVEL</small></article>
<article class="stat-card"><span class="stat-icon gold">◈</span><small>HACKER CHIPS</small><strong><?= (int)$user['chips'] ?></strong><small>VIRTUAL LEARNING CURRENCY</small></article>
<article class="stat-card"><span class="stat-icon cyan">◎</span><small>MISSIONS CLEARED</small><strong><?=$done?> <i>/ 5</i></strong><small>ACCESSIBILITY ZONES RESTORED</small></article>
<article class="stat-card"><span class="stat-icon green">♜</span><small>OPERATOR LEVEL</small><strong><?= (int)$user['level'] ?></strong><small><?= $done===5?'LEGENDARY CANDIDATE':'KEEP BUILDING YOUR SKILLS' ?></small></article></div>
<div class="section-row"><div><p class="eyebrow">ACTIVE OPERATIONS</p><h2>Your mission map</h2></div><a class="text-link" href="?page=missions">VIEW ALL MISSIONS →</a></div>
<div class="mission-grid"><?php foreach(mission_data() as $id=>$m): ?><a class="mission-card" href="?page=missions#mission<?=$id?>"><div class="mission-top"><span class="mission-number">0<?=$id?></span><span class="mission-state"><?=$id && in_array($id,$completions)?'✓ CLEARED':'LOCK SIGNAL'?></span></div><h3><?=h($m[0])?></h3><p><?=h($m[1])?></p><div class="card-foot"><span>+<?=$m[5]?> XP</span><span>OPEN BRIEF ↗</span></div></a><?php endforeach; ?></div>
<?php elseif ($page==='missions'): ?>
<div class="page-head"><div><p class="eyebrow">FIELD OPERATIONS / 02</p><h1>Five zones. One inclusive web.</h1><p class="muted">Complete each challenge to restore another part of the digital world.</p></div><span class="date-tag"><?=$done?> OF 5 CLEARED</span></div>
<div class="mission-list"><?php foreach(mission_data() as $id=>$m): $cleared=in_array($id,$completions); ?><article class="mission-detail panel" id="mission<?=$id?>"><div class="mission-number large">0<?=$id?></div><div class="mission-info"><div class="mission-meta"><span><?=$m[1]?></span><span class="<?=$cleared?'cleared':''?>"><?=$cleared?'✓ MISSION CLEARED':'MISSION AVAILABLE'?></span></div><h2><?=h($m[0])?></h2><p><?=h($m[2])?></p><div class="learning-note"><b>GHOST KNOWLEDGE FILE</b><br><?=h($m[4])?></div>
<?php if(!$cleared): ?><form method="post" class="challenge-form"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="complete_mission"><input type="hidden" name="mission_id" value="<?=$id?>"><label for="answer<?=$id?>">Your repair / answer</label><input id="answer<?=$id?>" name="answer" required placeholder="Type your solution in your own words"><button class="btn primary">SUBMIT SOLUTION ↗</button><details><summary>Ask GHOST for a hint</summary><p><?=h($m[3])?></p></details></form><?php else: ?><p class="success-text">Zone restored. Your reward is recorded in the operator log.</p><?php endif; ?></div><div class="mission-reward">+<?=$m[5]?><small>XP</small><br>+<?=$m[6]?><small>CHIPS</small></div></article><?php endforeach; ?></div>
<?php elseif ($page==='roulette'): ?>
<div class="page-head"><div><p class="eyebrow">CHANCE PROTOCOL / 03</p><h1>Risk Roulette</h1><p class="muted">Let chance choose your next accessibility training modifier.</p></div><span class="date-tag">NO MONEY · NO BETS</span></div>
<section class="roulette-layout panel"><div class="wheel-wrap"><div class="wheel-pointer">▼</div><div class="wheel" id="wheel"><div class="wheel-center">UX<br><small>SPIN</small></div></div></div><div class="roulette-copy"><p class="eyebrow">THE NEXT MOVE IS UNKNOWN</p><h2>Take a calculated risk.</h2><p>Every result is a learning prompt. The wheel does not take chips or remove earned rewards.</p><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><button class="btn primary" id="spin-button" name="action" value="roulette">SPIN THE WHEEL ↗</button></form>
<?php if($roulette): ?><div class="result-box" role="status"><small>YOUR RESULT</small><strong><?=h($roulette[0])?></strong><span>Practice reward: +<?=$roulette[1]?> XP · +<?=$roulette[2]?> chips</span><p class="tiny muted">This is a suggested practice bonus. Mission rewards are granted only after a correct answer.</p></div><?php endif; ?></div></section>
<div class="note-box">Fair play: each spin is selected randomly and transparently from six equal categories. No payment, betting or loss of existing rewards.</div>
<?php elseif ($page==='ghost'): ?>
<div class="page-head"><div><p class="eyebrow">AI COMPANION / 04</p><h1>Talk to GHOST.</h1><p class="muted">Your ethical hacking coach. Available even without an AI API key.</p></div><span class="status"><i></i> OFFLINE KNOWLEDGE MODE</span></div>
<section class="chat-panel panel"><div class="chat-head"><span class="ghost-orb">✧</span><div><b>GHOST // ACCESSIBILITY COACH</b><small>Educational fallback · no external AI connection</small></div></div><div class="chat-messages" id="chat-messages" aria-live="polite"><div class="message ghost-message"><b>GHOST</b><p>I'm here, operator. Ask me about contrast, keyboard navigation, forms, plain language or inclusive design.</p></div></div><form id="chat-form" class="chat-form"><label class="sr-only" for="chat-input">Message GHOST</label><input id="chat-input" placeholder="Ask about an accessibility barrier..." autocomplete="off" required><button class="btn primary">SEND ↗</button></form><div class="quick-prompts"><button type="button" data-prompt="How do I improve color contrast?">Color contrast</button><button type="button" data-prompt="How does keyboard navigation work?">Keyboard access</button><button type="button" data-prompt="How do I make a form accessible?">Accessible forms</button></div></section>
<?php elseif ($page==='bluff'): ?>
<div class="page-head"><div><p class="eyebrow">INTELLIGENCE TEST / 05</p><h1>Bluff the AI.</h1><p class="muted">One good repair. Two misleading answers. Can you spot the bluff?</p></div><span class="date-tag">CARD 001 · COMMON</span></div>
<section class="bluff-card panel"><div class="card-rarity">✦ COMMON ACCESSIBILITY CARD</div><p class="eyebrow">THE PROBLEM</p><h2>A button has poor contrast. Users struggle to read its label.</h2><p>Which repair makes the button easier to perceive?</p><form method="post" id="bluff-form"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="bluff_answer">
<label class="answer-option"><input type="radio" name="choice" value="A" required><span><b>A</b> Increase contrast between the text and background.</span></label>
<label class="answer-option"><input type="radio" name="choice" value="B"><span><b>B</b> Make the label text smaller.</span></label>
<label class="answer-option"><input type="radio" name="choice" value="C"><span><b>C</b> Remove the button label and keep only an icon.</span></label>
<button class="btn primary">REVEAL THE BLUFF ↗</button></form><p class="tiny muted">One-time reward: +50 XP and +15 Hacker Chips. Incorrect answers never remove points.</p></section>
<?php elseif ($page==='scanner'): ?>
<div class="page-head"><div><p class="eyebrow">DIAGNOSTIC LAB / 06</p><h1>Accessibility scanner.</h1><p class="muted">Investigate a deliberately flawed demo interface, apply fixes, then verify the changes.</p></div><span class="date-tag">LOCAL DEMO SCAN</span></div>
<div class="scanner-grid"><section class="demo-site panel" id="demo-site"><div class="demo-browser"><i></i><i></i><i></i><span>gatekeeper.example / access</span></div><div class="demo-content"><p class="eyebrow">GATEKEEPER PORTAL</p><h2>Welcome to the system</h2><p class="demo-low">Important account information is displayed here in very pale text.</p><button class="bad-button" id="demo-button">Continue</button><div class="demo-field"><input id="demo-email" placeholder="Email"></div><img src="assets/abstract-mark.svg" alt=""><p class="tiny muted">This is an intentionally simplified training sample, not a real website audit.</p></div></section>
<section class="scan-results panel"><p class="eyebrow">GHOST DIAGNOSTICS</p><h2>Detected training issues</h2><ul class="issue-list" id="issue-list"><li><b>01</b><span>Low-contrast text</span><em>Needs repair</em></li><li><b>02</b><span>Unclear form label</span><em>Needs repair</em></li><li><b>03</b><span>Missing descriptive image text</span><em>Needs repair</em></li></ul><button class="btn primary full" id="repair-demo">APPLY DEMO REPAIRS ↗</button><button class="btn secondary full" id="rescan-demo">RUN CHECK AGAIN</button><div class="scan-score"><small>DEMO CHECKLIST</small><strong id="scan-score">0 / 3</strong><div class="progress"><span id="scan-progress" style="width:0%"></span></div></div><p class="tiny muted" id="scan-note" aria-live="polite">No fixes applied yet. This checklist verifies only the three training changes shown above; it is not a WCAG certification.</p></section></div>
<?php elseif ($page==='rewards'): ?>
<div class="page-head"><div><p class="eyebrow">OPERATOR RECORD / 07</p><h1>Rewards & achievements.</h1><p class="muted">Your progress is earned through verified learning actions.</p></div><span class="date-tag">LEVEL <?= (int)$user['level'] ?></span></div>
<div class="stats-grid"><article class="stat-card"><small>TOTAL XP</small><strong><?= (int)$user['xp'] ?></strong></article><article class="stat-card"><small>HACKER CHIPS</small><strong><?= (int)$user['chips'] ?></strong></article><article class="stat-card"><small>MISSIONS</small><strong><?=$done?> / 5</strong></article></div>
<div class="section-row"><div><p class="eyebrow">ACHIEVEMENT WALL</p><h2>Badges</h2></div></div><div class="badge-grid"><?php $badges=[['First Infiltration',$done>=1],['Contrast Master',in_array(1,$completions)],['Keyboard Ninja',in_array(2,$completions)],['Plain Language Pro',in_array(3,$completions)],['Interaction Guardian',in_array(4,$completions)],['Legendary Hacker',$done===5]]; foreach($badges as $b): ?><div class="badge-card <?=$b[1]?'unlocked':''?>"><span><?=$b[1]?'✦':'◇'?></span><b><?=h($b[0])?></b><small><?=$b[1]?'UNLOCKED':'LOCKED'?></small></div><?php endforeach; ?></div>
<div class="section-row"><div><p class="eyebrow">TRANSACTION LOG</p><h2>Recent activity</h2></div></div><div class="table-panel"><?php if(!$history): ?><p class="muted">No rewards yet. Complete your first mission to start your log.</p><?php else: ?><table><thead><tr><th>Activity</th><th>XP</th><th>Chips</th><th>Date</th></tr></thead><tbody><?php foreach($history as $item): ?><tr><td><?=h($item['description'])?></td><td>+<?=$item['xp']?></td><td>+<?=$item['chips']?></td><td><?=h($item['created_at'])?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?></div>
<?php elseif ($page==='accessibility'): ?>
<div class="page-head"><div><p class="eyebrow">INCLUSIVE INTERFACE / 08</p><h1>Accessibility center.</h1><p class="muted">Adjust the interface to make your experience more comfortable.</p></div><span class="date-tag">YOUR PREFERENCES</span></div>
<section class="settings-panel panel"><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf_token())?>"><input type="hidden" name="action" value="save_preferences">
<label class="setting-row"><span><b>Larger text</b><small>Increase the base text size across the interface.</small></span><input type="checkbox" name="large_text" <?=$preferences['large_text']?'checked':''?>></label>
<label class="setting-row"><span><b>High contrast</b><small>Use stronger borders and brighter text.</small></span><input type="checkbox" name="high_contrast" <?=$preferences['high_contrast']?'checked':''?>></label>
<label class="setting-row"><span><b>Reduced motion</b><small>Reduce non-essential movement and transitions.</small></span><input type="checkbox" name="reduced_motion" <?=$preferences['reduced_motion']?'checked':''?>></label>
<label class="setting-row"><span><b>Dyslexia-friendly font</b><small>Use a more spacious sans-serif font option.</small></span><input type="checkbox" name="dyslexia_font" <?=$preferences['dyslexia_font']?'checked':''?>></label>
<button class="btn primary">SAVE PREFERENCES ↗</button></form></section>
<div class="note-box">These controls change this application’s presentation. Accessibility is broader than settings: semantic structure, keyboard support, clear language and testing are also essential.</div>
<?php endif; ?>
<footer class="footer"><span>THE UX HEIST © 2089 // TRAINING SIMULATION</span><span>BUILT FOR AN INTERNET THAT INCLUDES EVERYONE.</span></footer>
</main></div>
<?php endif; ?>
<script src="assets/app.js"></script>
</body></html>
