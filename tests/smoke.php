<?php
declare(strict_types=1);

const DATABASE = 'userinfo_test';
const BASE = 'http://127.0.0.1:8099';

$db = new mysqli('localhost', 'root', '');
$db->query('DROP DATABASE IF EXISTS ' . DATABASE);
$db->query('CREATE DATABASE ' . DATABASE);
$db->select_db(DATABASE);
$db->multi_query(file_get_contents(__DIR__ . '/../database/schema.sql'));
while ($db->more_results()) {
    $db->next_result();
}

$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:8099', '-t', __DIR__ . '/../public'],
    [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
    $pipes,
    null,
    ['DB_NAME' => DATABASE] + getenv()
);
register_shutdown_function(function () use ($server, $db): void {
    proc_terminate($server);
    $db->query('DROP DATABASE IF EXISTS ' . DATABASE);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', 8099); $i++) {
    usleep(100000);
}

final class Browser
{
    private CurlHandle $curl;
    public string $csrf = '';

    public function __construct()
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true]);
    }

    public function send(string $path, ?string $body = null, array $headers = []): array
    {
        curl_setopt_array($this->curl, [CURLOPT_URL => BASE . $path, CURLOPT_HTTPHEADER => $headers]);
        if ($body === null) {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt_array($this->curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]);
        }
        $response = (string) curl_exec($this->curl);
        if (preg_match('/(?:name="csrf" value|csrf-token" content)="([0-9a-f]+)"/', $response, $match)) {
            $this->csrf = $match[1];
        }
        return [curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE), $response, curl_getinfo($this->curl, CURLINFO_REDIRECT_URL)];
    }

    public function form(string $path, array $fields): array
    {
        $this->send($path);
        return $this->send($path, http_build_query(['csrf' => $this->csrf] + $fields));
    }

    public function api(string $action, array $body = []): array
    {
        [$status, $response] = $this->send("/api.php?action=$action", json_encode((object) $body), ["X-CSRF-Token: $this->csrf"]);
        return [$status, json_decode($response, true)];
    }
}

$failures = 0;
function check(string $name, bool $passed): void
{
    global $failures;
    $failures += $passed ? 0 : 1;
    echo ($passed ? 'PASS ' : 'FAIL ') . $name . PHP_EOL;
}

function sign_up(string $name, string $email): Browser
{
    $browser = new Browser();
    [, , $target] = $browser->form('/signup.php', [
        'name' => $name, 'email' => $email, 'phone' => '9800000000',
        'password' => 'password123', 'confirm_password' => 'password123',
    ]);
    check("$email signs up", str_ends_with((string) $target, '/dashboard.php'));
    $browser->send('/dashboard.php');
    return $browser;
}

$at = fn (float $lat, float $speed = 0): array => ['lat' => $lat, 'lng' => 83.98, 'speed' => $speed, 'accuracy' => 5];

$guest = new Browser();
check('guest is sent to login', str_ends_with((string) $guest->send('/dashboard.php')[2], '/index.php'));
check('guest cannot use the API', $guest->api('state')[0] === 401);

$asha = sign_up('<b>Asha</b>', 'asha@example.com');
$ram = sign_up('Ram', 'ram@example.com');
check('names are escaped', !str_contains($asha->send('/dashboard.php')[1], '<b>Asha'));

$other = new Browser();
$fields = ['name' => 'X', 'email' => 'ram@example.com', 'phone' => '9800000000', 'password' => 'password123', 'confirm_password' => 'password123'];
check('duplicate email is refused', str_contains($other->form('/signup.php', $fields)[1], 'already has an account'));
check('mismatched passwords are refused', str_contains($other->form('/signup.php', ['confirm_password' => 'nope'] + $fields)[1], 'do not match'));
check('wrong password is refused', str_contains($other->form('/index.php', ['email' => 'ram@example.com', 'password' => 'x'])[1], 'Incorrect'));
check('unknown email is refused', str_contains($other->form('/index.php', ['email' => 'no@example.com', 'password' => 'x'])[1], 'Incorrect'));
check('SQL injection is refused', str_contains($other->form('/index.php', ['email' => "' OR '1'='1", 'password' => 'x'])[1], 'Incorrect'));
check('login works', str_ends_with((string) $other->form('/index.php', ['email' => 'ram@example.com', 'password' => 'password123'])[2], '/dashboard.php'));
$other->send('/dashboard.php');
$other->form('/logout.php', []);
check('logout works', $other->api('state')[0] === 401);

[$status, $state] = $asha->api('create', ['name' => 'Demo']);
$code = $state['ride']['code'] ?? '';
check('ride is created', $status === 200 && strlen($code) === 6 && $state['ride']['isLeader']);
check('second ride is refused', $asha->api('create', ['name' => 'Again'])[0] === 422);
check('bad code is refused', $ram->api('join', ['code' => 'ZZZZZZ'])[0] === 422);
check('ride is joined', count($ram->api('join', ['code' => strtolower($code)])[1]['members'] ?? []) === 2);
check('requests without a token are refused', (function () use ($ram): bool {
    return $ram->send('/api.php?action=leave', '{}')[0] === 403;
})());

$asha->api('location', $at(28.2, 30));
$seen = $ram->api('state')[1]['members'][1];
check('riders see each other', $seen['lat'] === 28.2 && $seen['status'] === 'moving');
check('bad coordinates are refused', $asha->api('location', $at(120))[0] === 422);
$asha->api('location', $at(28.20003));
check('jitter adds no distance', $asha->api('state')[1]['members'][0]['distance'] < 0.001);
$asha->api('location', $at(28.21, 40));
$mine = $asha->api('state')[1]['members'][0];
check('distance and top speed are tracked', abs($mine['distance'] - 1.11) < 0.02 && $mine['maxSpeed'] === 40.0 || $mine['maxSpeed'] === 40);

$asha->api('pause', ['active' => true]);
$asha->api('location', $at(28.5));
$seen = $ram->api('state')[1]['members'][1];
check('pause hides the location', $seen['lat'] === null && $seen['status'] === 'paused');
$asha->api('pause', ['active' => false]);
$asha->api('location', $at(28.5));
check('resume adds no distance', abs($asha->api('state')[1]['members'][0]['distance'] - 1.11) < 0.02);

$db->query('UPDATE ride_members SET located_at = NOW() - INTERVAL 1 MINUTE');
check('silent riders go offline', $ram->api('state')[1]['members'][1]['status'] === 'offline');

$asha->api('sos', ['active' => true]);
check('SOS reaches the other rider', $ram->api('state')[1]['members'][1]['sos'] === true);
$asha->api('sos', ['active' => false]);
check('SOS can be cleared', $ram->api('state')[1]['members'][1]['sos'] === false);

$ram->api('leave');
check('leaving keeps the ride going', count($asha->api('state')[1]['members']) === 1);
check('rejoining works', $ram->api('join', ['code' => $code])[0] === 200);
$asha->api('leave');
check('leader ends the ride for all', $ram->api('state')[1]['ride'] === null);
check('ended ride cannot be joined', $ram->api('join', ['code' => $code])[0] === 422);
check('project files are not served', !str_contains($guest->send('/.git/config')[1], '[core]') && !str_contains($guest->send('/../src/bootstrap.php')[1], 'mysqli'));

echo $failures === 0 ? "All checks passed\n" : "$failures failed\n";
exit($failures === 0 ? 0 : 1);
