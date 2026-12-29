<?php
if (! defined('VW_INSTALLER')) {
    http_response_code(404);
    exit;
}
function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$ready = ! in_array(false, array_column($checks, 1), true);
// Show the URL-relative folder, never the cPanel account name or full filesystem path.
$relative = trim(rawurldecode((string) parse_url($url, PHP_URL_PATH)), '/');
$approvalPath = ($relative === '' ? '' : $relative.'/').'voloweb-approve.txt';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>VoloWeb Credentials · Certificate Generator &amp; Verification System</title>
<link rel="icon" href="mark.png">
<link rel="preload" href="brand.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="setup.css">
<script src="setup.js" defer></script>
</head>
<body>
<svg class="symbols" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
<symbol id="check" viewBox="0 0 24 24"><path d="m5 12 4 4L19 6"/></symbol>
<symbol id="lock" viewBox="0 0 24 24"><rect x="4" y="10" width="16" height="12" rx="3"/><path d="M7 10V7a5 5 0 0 1 10 0v3m-5 5v2"/></symbol>
<symbol id="arrow" viewBox="0 0 24 24"><path d="M4 12h16m-7-7 7 7-7 7"/></symbol>
<symbol id="globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9.5"/><ellipse cx="12" cy="12" rx="4" ry="9.5"/><path d="M3 9h18M3 15h18"/></symbol>
</svg>
<header><div class="top"><img src="voloweb.webp" alt="VoloWeb"><span>Credentials</span><small><svg><use href="#lock"/></svg>Secure setup</small></div></header>
<main class="shell">
<aside>
<h1>Set up your portal</h1>
<p class="vw-product">Certificate Generator &amp; Verification System</p>
<ol aria-label="Installation progress">
<?php foreach (['Server check', 'Database', 'Administrator', 'Finish'] as $n => $label) { ?>
<li <?= $n === 0 ? 'aria-current="step"' : ''?>><span><b><?= $n + 1?></b><svg><use href="#check"/></svg></span><?= h($label)?></li>
<?php }?>
</ol>
<div class="destination"><small><svg><use href="#globe"/></svg>Portal address</small><strong><?= h($url)?></strong></div>
</aside>
<form id="setup" method="post" action="./install.php" novalidate data-available="<?= $ready ? 'yes' : 'no'?>">
<noscript>Enable JavaScript to run the server checks.</noscript>
<section>
<h2 tabindex="-1">Check your hosting</h2>
<p>We'll check this folder before setting up your database.</p>
<ul class="checks">
<?php foreach ($checks as [$label,$ok,$help]) { ?>
<li class="<?= $ok ? 'pass' : 'fail'?>"><span><?= h($label)?></span><strong><?= $ok ? 'Ready' : 'Check'?></strong><?php if (! $ok) { ?><small><?= h($help)?></small><?php }?></li>
<?php }?>
<li id="routing"><span>URL routing</span><strong>Checking…</strong><small hidden>Make sure .htaccess was extracted and Apache rewrites are enabled. Ask your host to allow rewrites for this folder.</small></li>
</ul>
<div id="owner">
<strong>Confirm site ownership</strong>
<?php if ($ready) { ?>
<p class="help">Download the approval file, then upload it beside <b>install.php</b> with File Manager or SFTP. Return to this browser to continue.</p>
<a class="vw-download" href="./install.php?approve=1" download="voloweb-approve.txt">Download approval file <span aria-hidden="true">↓</span></a>
<code class="key-path">Document Root / <?=h($approvalPath)?></code>
<?php } else { ?>
<p class="help">Complete the checks above and reload to download the approval file.</p>
<?php } ?>
</div>
</section>
<section hidden>
<h2 tabindex="-1">Connect your database</h2>
<p>Use an empty MySQL or MariaDB database. Grant a dedicated user privileges on that database only.</p>
<div class="fields">
<div class="pair">
<label>Host<input name="host" value="localhost" required autocapitalize="none" spellcheck="false"></label>
<label>Port<input type="number" name="port" min="1" max="65535" value="3306" required></label>
</div>
<label>Database name<input name="database" placeholder="account_credentials" required autocapitalize="none" spellcheck="false"></label>
<label>Database username<input name="username" placeholder="account_user" required autocomplete="off" autocapitalize="none" spellcheck="false"></label>
<label>Database password<input type="password" name="dbpass" required autocomplete="off"></label>
<details id="storage"><summary>Private application folder</summary>
<label>Directory path<input name="private" required spellcheck="false"></label>
<p class="help">Use an empty folder outside all public websites. We'll create the last folder if needed. Your portal address stays the same.</p></details>
</div>
</section>
<section hidden>
<h2 tabindex="-1">Create your administrator</h2>
<p>Use this account to manage credentials, signatures and team access.</p>
<div class="fields">
<label>Organization<input name="organization" autocomplete="organization" maxlength="100" required></label>
<label>Official website<input name="website" type="url" placeholder="https://example.org" maxlength="180" required></label>
<label>Public support email<input name="support" type="email" maxlength="180" required></label>
<label>Administrator name<input name="name"  autocomplete="name" required maxlength="120"></label>
<label>Email address<input name="email" type="email" autocomplete="email" required maxlength="200"></label>
<label>Password<input type="password" name="password" minlength="12" maxlength="72" required autocomplete="new-password" aria-describedby="passwordhint"></label>
<small id="passwordhint">Use at least 12 characters and a different password from MySQL.</small>
<label>Confirm password<input name="confirm" type="password" minlength="12" maxlength="72" required autocomplete="new-password"></label>
</div>
<p class="notice">Your organization starts with an empty workspace. No certificates or emails will be sent.</p>
</section>
<section hidden>
<div class="success"><svg><use href="#check"/></svg></div>
<h2 tabindex="-1">Your portal is ready</h2>
<p>Setup is locked. Sign in to configure email, enable two-factor authentication and upload your authorized signature.</p>
<a id="sign-in" class="action" href="./login">Sign in to Credentials <svg><use href="#arrow"/></svg></a>
<div class="next">
<h3>Keep a copy of this path</h3><p class="help">Back up this private application folder together with your database.</p><code id="saved"></code>
<h3>For queued email and bulk issuance</h3><p class="help">Confirm the PHP path runs PHP 8.3 or newer, then add this command once per minute in cPanel Cron Jobs. Leave the billing site’s PHP settings unchanged.</p><code id="cron"></code>
<button type="button" id="copy">Copy command</button>
</div>
</section>
<p id="problem" role="alert" tabindex="-1" hidden></p>
<div class="controls">
<button id="back" type="button" hidden>Back</button>
<button class="action" id="submit" type="submit" disabled><span>Checking hosting…</span><svg><use href="#arrow"/></svg></button>
</div>
<div id="status" role="status" aria-live="polite"></div>
</form>
</main>
</body>
</html>
