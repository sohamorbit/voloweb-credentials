<?php

use App\Models\User;
use App\Support\Portal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (! defined('VW_INSTALLER')) {
    http_response_code(404);
    exit;
}
umask(0077);
const PAYLOAD_HASH = 'WIZARD_PAYLOAD_SHA256';
const PAYLOAD_START = "<?php http_response_code(404); exit; __halt_compiler();\n";
const OWNER_FILE = __DIR__.'/voloweb-approve.txt';
const LOCATION_FILE = __DIR__.'/portal-location.php';
class SetupProblem extends RuntimeException
{
}

function ensureSetup(bool $test, string $help): void
{
    if (! $test) {
        throw new SetupProblem($help);
    }
}
function respondSetup(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($data, JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES);
    exit;
}
function field(string $key): string
{
    $v = $_POST[$key] ?? '';
    ensureSetup(is_string($v) && ! preg_match('/[\x00-\x1f\x7f]/', $v), 'Use a single line for each field.');

    return $v;
}
function setupBrowser(string $url, bool $allowCreate): string
{
    $name = '__Host-vwsetup-'.substr(hash('sha256', $url), 0, 16);
    $browser = $_COOKIE[$name] ?? '';
    if (! is_string($browser) || ! preg_match('/^[a-f0-9]{64}$/D', $browser)) {
        ensureSetup($allowCreate, 'Return to install.php in the original browser with cookies enabled.');
        $browser = bin2hex(random_bytes(32));
        ensureSetup(setcookie($name, $browser, [
            'expires' => time() + 86400,
            'path' => '/',
            'secure' => true,
            'httponly' => true,
            'samesite' => 'Strict',
        ]), 'Unable to start a private setup session.');
    }

    return hash('sha256', $url."\n".$browser);
}

function approvalText(string $browser): string
{
    return "VoloWeb Credentials site approval\nUpload only the file downloaded in your own setup window.\n"
        .hash('sha256', $browser)."\n";
}

function verifyUpload(string $browser)
{
    $help = 'Upload voloweb-approve.txt beside install.php using your hosting file manager. Use the file from this browser and keep its original name.';
    ensureSetup(is_file(OWNER_FILE) && ! is_link(OWNER_FILE) && filesize(OWNER_FILE) < 512, $help);
    $lock = @fopen(OWNER_FILE, 'rb');
    ensureSetup($lock && flock($lock, LOCK_EX | LOCK_NB), 'Another setup request is running. Try again shortly.');
    clearstatcache();
    $stat = fstat($lock);
    ensureSetup($stat && $stat['nlink'] === 1 && $stat['ino'] === @fileinode(OWNER_FILE)
        && $stat['mtime'] > time() - 86400 && ! is_link(OWNER_FILE), $help);
    $text = stream_get_contents($lock, 512);
    ensureSetup(is_string($text) && hash_equals(approvalText($browser), str_replace("\r\n", "\n", $text)), $help);

    return $lock;
}

function portalAddress(): string
{
    $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
    ensureSetup((bool) preg_match('/\A[a-z0-9][a-z0-9.-]*(?::[0-9]{1,5})?\z/D', $host) && filter_var('https://'.$host, FILTER_VALIDATE_URL), 'Use the HTTPS address of the actual portal.');
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    ensureSetup(basename($script) === 'install.php' && empty($_SERVER['PATH_INFO']), 'Open install.php directly in the installation folder.');
    $path = trim(dirname($script), '/');
    $base = 'https://'.$host;
    if ($path !== '') {
        foreach (explode('/', $path) as $segment) {
            $part = rawurldecode($segment);
            ensureSetup($part !== '' && $part !== '..' && $part !== '.' && ! preg_match('~[/\\\\\x00-\x1f]~', $part), 'Choose a folder name without path separators.');
            $base .= '/'.rawurlencode($part);
        }
    }

    return $base;
}
function requirements(): array
{
    $missing = [];
    foreach (explode(' ', 'ctype curl dom fileinfo filter gd hash iconv json libxml mbstring openssl pdo pdo_mysql session tokenizer xml zip zlib') as $ext) {
        if (! extension_loaded($ext)) {
            $missing[] = $ext;
        }
    }
    foreach ([
        'imagettftext',
        'imagepng',
        'imagejpeg',
        'flock',
        'random_bytes',
        'hash_file',
        'stream_copy_to_stream',
        'ini_parse_quantity',
    ] as $fn) {
        if (! function_exists($fn)) {
            $missing[] = $fn.'()';
        }
    }
    $limit = ini_get('memory_limit');
    $memory = function_exists('ini_parse_quantity') ? ini_parse_quantity($limit) : 0;
    $package = is_file(__DIR__.'/setup-package.php') && is_file(__DIR__.'/build/manifest.json') && is_file(__DIR__.'/credentials.png') && is_file(__DIR__.'/index.php');

    return [
        ['PHP '.PHP_VERSION.' with HTTPS', true, ''],
        [
            'PHP extensions',
            ! $missing,
            'Enable '.implode(', ', $missing).' in PHP Selector or ask your host.',
        ],
        [
            'Memory limit · '.($memory < 0 ? 'unlimited' : $limit),
            $memory < 0 || $memory >= 128 * 1024 * 1024,
            'Raise memory_limit to at least 128M in MultiPHP INI Editor. 256M is recommended for PDF export.',
        ],
        [
            'Application files',
            $package,
            'Extract the complete installer again. Check setup-package.php and the build folder.',
        ],
        [
            'Public folder access',
            is_writable(__DIR__) && is_file(__DIR__.'/.htaccess'),
            'Enable Show Hidden Files in File Manager and check .htaccess was extracted. PHP needs write access to this folder.',
        ],
    ];
}
function suggestDirectory(string $key): string
{
    $doc = realpath($_SERVER['DOCUMENT_ROOT']) ?: __DIR__;
    $home = dirname($doc);
    if (preg_match('~^(/home[0-9]*/[^/]+)(?:/|$)~', $doc, $m)) {
        $home = $m[1];
    }
    if (preg_match('~^(.+)/(?:public_html|httpdocs|htdocs|www)(?:/|$)~i', $doc, $m)) {
        $home = $m[1];
    }

    return rtrim($home, '/').'/credentials-'.substr(hash('sha256', $key), 0, 10);
}
function privateDirectory(string $owner): string
{
    $path = rtrim(trim(field('private')), '/');
    $folder = basename($path);
    $parent = @realpath(dirname($path));
    $doc = @realpath($_SERVER['DOCUMENT_ROOT']);
    ensureSetup(str_starts_with($path, '/') && $parent && $doc && $folder !== '.' && $folder !== '..' && preg_match('~^[\p{L}\p{N}_. -]{1,100}$~uD', $folder), 'Choose a new folder under an existing writable private directory. Use its full path in File Manager.');
    $dir = rtrim($parent, '/').'/'.$folder;
    ensureSetup(! str_starts_with($dir.'/', $doc.'/') && ! str_starts_with(__DIR__.'/', $dir.'/') && ! preg_match('~/(?:public_html|htdocs|httpdocs|www)(?:/|$)~i', $dir) && ! is_link($dir), 'Private files must be outside every web root. Use a new folder under your account home, outside public_html.');
    if (file_exists($dir)) {
        ensureSetup(is_dir($dir) && is_writable($dir) && is_readable($dir), 'PHP cannot write to this private directory. Choose another path in your account home.');
        $entries = array_diff(scandir($dir), ['.', '..']);
        ensureSetup(! $entries || (! is_link($dir.'/.setup-owner') && hash_equals($owner, (string) @file_get_contents($dir.'/.setup-owner'))), 'This private folder is in use. Choose a new empty folder. Existing files have been left in place.');
    } else {
        ensureSetup(is_writable($parent), 'PHP cannot create the private folder here. Choose a writable directory outside public_html or ask the host to allow access.');
    }
    $free = function_exists('disk_free_space') ? @disk_free_space($parent) : false;
    ensureSetup($free === false || $free > 110 * 1024 * 1024, 'Allow at least 110 MB of free disk space before setup.');

    return $dir;
}
function connectSetup(string $owner): array
{
    $db = array_map(fn ($k) => trim(field($k)), ['host', 'port', 'database', 'username']);
    [$host,$port,$name,$user] = $db;
    $pass = field('dbpass');
    ensureSetup(preg_match('~^[A-Za-z0-9][A-Za-z0-9.-]{0,252}$~D', $host) && ctype_digit($port) && (int) $port >= 1 && (int) $port <= 65535, 'Use a MySQL hostname such as localhost and a port between 1 and 65535.');
    foreach ([$name, $user] as $v) {
        ensureSetup((bool) preg_match('/\A[a-zA-Z0-9_.-]{1,64}\z/D', $v), 'Enter the full database name and user from cPanel, including account prefixes.');
    }
    ensureSetup(! in_array(strtolower($name), ['mysql', 'performance_schema', 'information_schema', 'sys']) && $pass !== '' && strtolower($user) !== 'root', 'Use a dedicated empty database with its own database user and password.');
    try {
        $pdo = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 6,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $maria = stripos($version, 'MariaDB') !== false;
        ensureSetup(version_compare(preg_replace('/^5\.5\.5-/', '', $version), $maria ? '10.3' : '5.7', '>='), 'Use MySQL 5.7+ or MariaDB 10.3+ with InnoDB enabled.');
        $tables = $pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_COLUMN);
        if ($tables) {
            $stmt = $pdo->prepare("SELECT TABLE_COMMENT FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vw_setup_guard'");
            $stmt->execute();
            ensureSetup(hash_equals($owner, (string) $stmt->fetchColumn()), 'This database already contains tables. Choose a new empty database dedicated to Credentials. Nothing was overwritten.');
        }

        return [$pdo, $db, ! $tables];
    } catch (PDOException $e) {
        throw new SetupProblem(match ((int) ($e->errorInfo[1] ?? 0)) {
            1045,1698 => 'MySQL rejected this user or password. Check the cPanel prefix and the database user’s password.',
            1044,1142 => 'Add this user to the selected database in cPanel and grant the required database privileges.',
            1049 => 'Database not found. Create it in cPanel and enter its full name including the account prefix.',
            default => 'Cannot connect to MySQL. Check the database hostname, port and user assignment. Try localhost on cPanel.'
        });
    }
}
function validateOwnerAccount(): array
{
    $name = trim(field('name'));
    $email = strtolower(trim(field('email')));
    $pass = field('password');
    ensureSetup($name !== '' && mb_strlen($name) <= 120 && filter_var($email, FILTER_VALIDATE_EMAIL) && strlen($email) <= 200, 'Enter a valid administrator name and email address.');
    ensureSetup(mb_strlen($pass) >= 12 && strlen($pass) <= 72 && trim($pass) === $pass && $pass === field('confirm'), 'Choose a matching password of at least 12 characters, up to 72 bytes, without leading or trailing spaces.');
    ensureSetup(! hash_equals($pass, field('dbpass')), 'Use a separate password for your administrator account.');

    $organization = trim(field('organization'));
    $website = trim(field('website'));
    $support = trim(field('support'));
    ensureSetup($organization !== '' && mb_strlen($organization) <= 100, 'Enter your organization name.');
    ensureSetup(strlen($website) <= 180 && filter_var($website, FILTER_VALIDATE_URL) && parse_url($website, PHP_URL_SCHEME) === 'https' && !parse_url($website, PHP_URL_USER), 'Use an HTTPS website address.');
    ensureSetup(filter_var($support, FILTER_VALIDATE_EMAIL) && strlen($support) <= 180, 'Provide a public support mailbox.');
    return [
        'name' => $name,
        'email' => $email,
        'password' => $pass,
        'organization' => $organization,
        'website' => $website,
        'support' => $support,
    ];
}
function savePrivate(string $path, string $data): void
{
    $temp = $path.'.'.bin2hex(random_bytes(6)).'.tmp';
    ensureSetup(@file_put_contents($temp, $data, LOCK_EX) === strlen($data) && @rename($temp, $path), 'Unable to save a setup file. Check disk space and folder ownership, then retry.');
}
function unpackPortal(string $dir, string $owner): void
{
    if (! file_exists($dir)) {
        ensureSetup(@mkdir($dir, 0700), 'Unable to create the private directory. Choose a different writable location.');
    }
    if (! is_file($dir.'/.setup-owner')) {
        ensureSetup(! array_diff(scandir($dir), ['.', '..']), 'The private directory is no longer empty. Choose another directory.');
        savePrivate($dir.'/.setup-owner', $owner);
    }
    if (is_file($dir.'/.unpacked') && hash_equals(PAYLOAD_HASH, file_get_contents($dir.'/.unpacked')) && is_file($dir.'/vendor/autoload.php')) {
        return;
    }
    $path = $dir.'/.setup.zip';
    $src = fopen(__DIR__.'/setup-package.php', 'rb');
    ensureSetup($src && fread($src, strlen(PAYLOAD_START)) === PAYLOAD_START, 'The application archive is incomplete. Upload the original ZIP again.');
    $target = fopen($path, 'wb');
    ensureSetup($target && stream_copy_to_stream($src, $target) !== false, 'Could not copy the package. Check free space and write access.');
    fclose($target);
    fclose($src);
    ensureSetup(hash_equals(PAYLOAD_HASH, hash_file('sha256', $path)), 'The package failed the integrity check. Replace setup-package.php from the original ZIP.');
    $zip = new ZipArchive();
    ensureSetup($zip->open($path) === true && $zip->extractTo($dir), 'Application extraction failed. Check ZipArchive, disk quota and file limits, then retry.');
    $zip->close();
    @unlink($path);
    foreach ([
        'vendor/autoload.php',
        'public/index.php',
        'public/build/manifest.json',
        'bootstrap/app.php',
        '.env.example',
        'artisan',
    ] as $file) {
        ensureSetup(is_file($dir.'/'.$file), 'A required file is missing. Check your cPanel disk quota and extract the complete package again.');
    }
    foreach ([
        'bootstrap/cache',
        'storage/logs',
        'storage/app/private',
        'storage/framework/cache/data',
        'storage/framework/sessions',
        'storage/framework/views',
    ] as $sub) {
        $p = $dir.'/'.$sub;
        if (! is_dir($p)) {
            @mkdir($p, 0700, true);
        }
        ensureSetup(is_writable($p), 'PHP cannot write to '.$sub.'. Check folder ownership and permissions.');
    }
    savePrivate($dir.'/.unpacked', PAYLOAD_HASH);
}
function configurePortal(string $dir, string $url, array $db): void
{
    [$host,$port,$name,$user] = $db;
    $state = $dir.'/.setup-db';
    $fingerprint = hash('sha256', json_encode([$host, $port, $name, $url]));
    if (is_file($state)) {
        ensureSetup(hash_equals($fingerprint, file_get_contents($state)), 'Resume using the same host, port, database and URL. Use a different new private folder to start over with another empty database.');
    } else {
        savePrivate($state, $fingerprint);
    }
    $key = $dir.'/.setup-key';
    if (! file_exists($key)) {
        savePrivate($key, 'base64:'.base64_encode(random_bytes(32)));
    }
    $session = substr(hash('sha256', $url), 0, 12);
    $env = file_get_contents($dir.'/.env.example');
    $values = [
        'APP_URL' => $url,
        'APP_KEY' => file_get_contents($key),
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_DATABASE' => $name,
        'DB_USERNAME' => $user,
        'SESSION_COOKIE' => 'vw_'.$session,
        'CACHE_PREFIX' => 'vw_'.$session,
        'VW_DB_SECRET_B64' => base64_encode(field('dbpass')),
        'SESSION_PATH' => parse_url($url, PHP_URL_PATH) ?: '/',
    ];
    foreach ($values as $k => $v) {
        $line = $k.'="'.$v.'"';
        $env = preg_match('/^'.$k.'=/m', $env) ? preg_replace_callback('/^'.$k.'=.*$/m', fn () => $line, $env) : rtrim($env)."\n".$line."\n";
    }
    savePrivate($dir.'/.env', $env);
}
function setUpDatabase(string $dir, string $url, string $owner, PDO $pdo, array $db, bool $empty, array $details): void
{
    if ($empty) {
        $pdo->exec('CREATE TABLE vw_setup_guard (id INT PRIMARY KEY) ENGINE=InnoDB COMMENT='.$pdo->quote($owner));
    }
    // Test grants on our own scratch table before any application migration.
    if (! $pdo->query("SHOW COLUMNS FROM vw_setup_guard LIKE 'parent_id'")->fetch()) {
        $pdo->exec('ALTER TABLE vw_setup_guard ADD COLUMN parent_id INT NULL, ADD INDEX vw_parent_idx (parent_id), ADD FOREIGN KEY (parent_id) REFERENCES vw_setup_guard(id)');
    }
    $pdo->beginTransaction();
    try {
        $pdo->exec('INSERT INTO vw_setup_guard (id) VALUES (1)');
        $pdo->exec('UPDATE vw_setup_guard SET parent_id=NULL WHERE id=1');
        $pdo->exec('DELETE FROM vw_setup_guard WHERE id=1');
    } finally {
        $pdo->rollBack();
    }
    configurePortal($dir, $url, $db);
    require $dir.'/vendor/autoload.php';
    $app = require $dir.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $config = config('database.connections.mysql');
    ensureSetup($app->isProduction() && config('app.url') === $url && ! config('app.debug') && config('database.default') === 'mysql' && ! $config['url'] && ! $config['unix_socket'] &&
      [$config['host'], (string) $config['port'], $config['database'], $config['username']] === $db && hash_equals($config['password'], field('dbpass')) &&
      hash_equals(config('app.key'), file_get_contents($dir.'/.setup-key')), 'Hosting environment variables are overriding setup. Ask the host to isolate PHP environment settings for this directory.');
    ensureSetup(hash_equals($owner, (string) DB::selectOne("SELECT TABLE_COMMENT AS ownership FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='vw_setup_guard'")?->ownership), 'Database ownership could not be verified. Check the selected database.');
    if ($kernel->call('migrate', ['--force' => true, '--no-interaction' => true]) !== 0) {
        throw new SetupProblem('Unable to complete table setup. Check database privileges and retry with the same details.');
    }
    DB::transaction(function () use ($details) {
        if (! DB::table('settings')->where('key', 'community_initialized')->exists()) {
            (new DatabaseSeeder())->run();
        }
        $role = DB::table('roles')->where('name', 'Super Admin')->value('id');
        ensureSetup((bool) $role && DB::table('certificate_templates')->count() >= 7, 'Initialization is incomplete. Check permissions and retry.');
        $existing = User::first();
        if ($existing) {
            ensureSetup(User::count() === 1 && $existing->role_id == $role && $existing->email === $details['email'] && password_verify($details['password'], $existing->password), 'An administrator already exists. Resume with the original account details. No password was changed.');

            return;
        }
        $brand = array_intersect_key($details, array_flip(['organization', 'website', 'support']));
        $settings = array_replace(Portal::settings(), $brand);
        DB::table('settings')->where('key', 'portal')->update(['value' => json_encode($settings, JSON_THROW_ON_ERROR)]);
        $user = new User(array_diff_key($details, $brand));
        $user->role_id = $role;
        $user->active = true;
        $user->saveOrFail();
        Portal::audit('First administrator created by browser setup', null, null, $user->id);
    });
    ensureSetup(is_file($dir.'/public/index.php') && User::where('active', true)->exists(), 'Portal checks did not complete. Retry with the same account details.');
    ensureSetup(! file_exists(LOCATION_FILE), 'This portal is already installed.');
    savePrivate(LOCATION_FILE, "<?php\nif (!defined('VW_PUBLIC_ENTRY')) { http_response_code(404); exit; }\nreturn ".var_export($dir, true).";\n");
    foreach (['/.setup-key', '/.setup-db', '/.setup-owner', '/.unpacked'] as $marker) {
        @unlink($dir.$marker);
    }
    @unlink(OWNER_FILE);
    @unlink(__DIR__.'/setup-package.php');
}
// cPanel can disable shell functions in the web PHP process. This only formats
// a command for the account owner to copy. It does not execute a shell.
function workerCommand(string $dir): string
{
    ensureSetup(! preg_match('/[%\x00-\x1f\x7f]/', $dir), 'Use a private folder path without control characters or percent signs for cron.');
    $path = "'".str_replace("'", "'\\''", $dir)."'";
    $binary = PHP_BINDIR.'/php';
    if (! preg_match('~^/opt/(?:cpanel/ea-php|alt/php)[0-9]+/(?:root/)?usr/bin/php$~D', $binary)) {
        $binary = '/usr/local/bin/php';
    }

    return 'cd '.$path.' && '.$binary.' artisan credentials:work --no-interaction >> /dev/null 2>&1';
}
function handleSetup(): never
{
    $phase = 'Server checks';
    try {
        ensureSetup($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SERVER['HTTP_X_VW_SETUP'] ?? '') === '1', 'Use the installation form in this browser.');
        $url = portalAddress();
        ensureSetup(($_SERVER['HTTP_ORIGIN'] ?? '') === 'https://'.strtolower($_SERVER['HTTP_HOST']), 'Open the installer directly at its HTTPS address.');
        foreach (requirements() as [,$ok,$help]) {
            ensureSetup($ok, $help);
        }
        $key = setupBrowser($url, false);
        $lock = verifyUpload($key);
        ensureSetup(! file_exists(LOCATION_FILE), 'Installation is already complete.');
        $phase = field('step');
        if ($phase === 'unlock') {
            respondSetup(['ok' => true, 'private' => suggestDirectory($key)]);
        }
        ensureSetup(in_array($phase, ['database', 'prepare', 'finish'], true), 'Unknown setup step.');
        $owner = hash('sha256', $key."\n".$url."\n".__DIR__);
        $dir = privateDirectory($owner);
        $cron = workerCommand($dir);
        [$pdo,$db,$empty] = connectSetup($owner);
        if ($phase === 'database') {
            respondSetup(['ok' => true]);
        }
        $details = validateOwnerAccount();
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }
        unpackPortal($dir, $owner);
        if ($phase === 'prepare') {
            respondSetup(['ok' => true]);
        }
        $phase = 'initialization';
        setUpDatabase($dir, $url, $owner, $pdo, $db, $empty, $details);
        respondSetup(['ok' => true, 'cron' => $cron]);
    } catch (SetupProblem $e) {
        respondSetup(['ok' => false, 'error' => $e->getMessage()], 422);
    } catch (Throwable $e) {
        $id = bin2hex(random_bytes(4));
        $tag = $e instanceof PDOException ? (int) ($e->errorInfo[1] ?? 0) : 0;
        error_log('VoloWeb setup '.$id.' '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine().' DB code '.$tag);
        $message = match (true) {
            in_array($tag, [1044, 1142, 1143, 1227]) => 'Assign the user to this database with all privileges in cPanel, then retry.',
            $phase === 'initialization' => 'Setup stopped while preparing the database. Check database privileges, PHP extensions and disk quota. Retry with the same details.',
            default => 'Check PHP permissions, available disk space and the complete installer files. Retry with the same details.'
        };
        respondSetup(['ok' => false, 'error' => $message.' PHP log reference '.$id.'.'], 500);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handleSetup();
}
try {
    $url = portalAddress();
    $checks = requirements();
    if (! in_array(false, array_column($checks, 1), true)) {
        $download = ($_GET['approve'] ?? '') === '1';
        $browser = setupBrowser($url, ! $download);
        if ($download) {
            header('Content-Type: text/plain; charset=UTF-8');
            header('Content-Disposition: attachment; filename="voloweb-approve.txt"');
            echo approvalText($browser);
            exit;
        }
    }
} catch (SetupProblem $e) {
    vwStop($e->getMessage());
}
require __DIR__.'/setup-page.php';
