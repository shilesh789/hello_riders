<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/rides.php';

function respond(int $status, array $body): never
{
    http_response_code($status);
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode($body);
    exit;
}

try {
    $user = current_user();
    if (!$user) {
        respond(401, ['error' => 'Please log in again.']);
    }
    $action = $_GET['action'] ?? '';
    $userId = (int) $user['id'];

    if ($action !== 'state') {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            respond(405, ['error' => 'Use POST.']);
        }
        if (!csrf_valid($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
            respond(403, ['error' => 'Refresh the page and try again.']);
        }
    }
    session_write_close();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    $input = is_array($input) ? $input : [];
    $text = fn (string $key): string => is_string($input[$key] ?? null) ? $input[$key] : '';

    match ($action) {
        'state' => null,
        'create' => create_ride($userId, $text('name')),
        'join' => join_ride($userId, $text('code')),
        'leave' => leave_ride($userId),
        'location' => update_location($userId, $input),
        'pause' => set_paused($userId, ($input['active'] ?? null) === true),
        'sos' => set_sos($userId, ($input['active'] ?? null) === true),
        default => respond(404, ['error' => 'Unknown action.']),
    };
    respond(200, ride_state($userId));
} catch (RideError $error) {
    respond(422, ['error' => $error->getMessage()]);
} catch (Throwable $error) {
    error_log((string) $error);
    respond(500, ['error' => 'Something went wrong. Please try again.']);
}
