<?php

declare(strict_types=1);

require_once __DIR__ . '/helpers/Env.php';
require_once __DIR__ . '/config/cors.php';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/helpers/Response.php';
require_once __DIR__ . '/helpers/Database.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/DashboardController.php';
require_once __DIR__ . '/controllers/ClinicController.php';
require_once __DIR__ . '/controllers/MedicineController.php';
require_once __DIR__ . '/controllers/SearchController.php';
require_once __DIR__ . '/controllers/StaffController.php';
require_once __DIR__ . '/controllers/AppointmentController.php';

Env::load(dirname(__DIR__) . '/.env');
$config = require __DIR__ . '/config/config.php';

header('Content-Type: application/json; charset=utf-8');

$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($requestUri, PHP_URL_PATH) ?: '/';

$basePos = strpos($path, '/index.php');
if ($basePos !== false) {
    $path = substr($path, $basePos + strlen('/index.php'));
}

if ($path === '/api/health' && $method === 'GET') {
    Response::success(['service' => 'healthbridge-api', 'status' => 'ok']);
    exit;
}

if ($path === '/api/auth/register' && $method === 'POST') {
    AuthController::register($config);
    exit;
}

if ($path === '/api/auth/signup' && $method === 'POST') {
    AuthController::signup($config);
    exit;
}

if ($path === '/api/auth/login' && $method === 'POST') {
    AuthController::login($config);
    exit;
}

if ($path === '/api/auth/verify-email' && $method === 'GET') {
    AuthController::verifyEmail($config);
    exit;
}

if ($method === 'GET' && $path === '/api/search') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    SearchController::search($db);
    exit;
}

if ($method === 'GET' && $path === '/api/search/nearby') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    SearchController::searchNearby($db);
    exit;
}

if ($method === 'GET' && $path === '/api/medicines') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    SearchController::listMedicines($db);
    exit;
}

if ($method === 'GET' && $path === '/api/search/clinics') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    SearchController::searchClinics($db);
    exit;
}

if ($method === 'GET' && $path === '/api/staff/invitation') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    StaffController::previewInvitation($db);
    exit;
}

if ($method === 'POST' && $path === '/api/staff/accept-invitation') {
    try {
        $db = Database::connection();
    } catch (Throwable $e) {
        Response::error('Database unavailable', 503);
        exit;
    }
    StaffController::acceptInvitation($db, $config);
    exit;
}

$adminVerifyClinicId = null;
$staffDeleteUserId = null;
if ($method === 'DELETE' && preg_match('#^/api/clinics/staff/(\d+)$#', $path, $sdm)) {
    $staffDeleteUserId = (int) ($sdm[1] ?? 0);
}

$staffInviteResend = $method === 'POST' && $path === '/api/clinics/staff/invite/resend';
if ($method === 'PUT' && preg_match('#^/api/admin/clinics/(\d+)/verify$#', $path, $matches)) {
    $adminVerifyClinicId = (int) ($matches[1] ?? 0);
}

$dashboardGetRoutes = [
    '/api/appointments',
    '/api/clinic/appointments',
    '/api/saved-clinics',
    '/api/reviews/user',
    '/api/search/recent',
    '/api/clinics/nearby',
    '/api/notifications/unread',
    '/api/clinics/status',
];

$needsAuth = false;
if ($method === 'GET' && in_array($path, $dashboardGetRoutes, true)) {
    $needsAuth = true;
}
if ($method === 'POST' && $path === '/api/appointments') {
    $needsAuth = true;
}
if ($method === 'POST' && $path === '/api/clinics/setup') {
    $needsAuth = true;
}
if ($adminVerifyClinicId !== null) {
    $needsAuth = true;
}

if ($method === 'GET' && $path === '/api/clinics/medicines') {
    $needsAuth = true;
}
if ($method === 'POST' && $path === '/api/clinics/medicines') {
    $needsAuth = true;
}
if ($method === 'PUT' && $path === '/api/clinics/medicines/bulk') {
    $needsAuth = true;
}
if ($method === 'PUT' && preg_match('#^/api/clinics/medicines/\d+$#', $path)) {
    $needsAuth = true;
}
if ($method === 'GET' && $path === '/api/medicines/search') {
    $needsAuth = true;
}
if ($method === 'POST' && $path === '/api/clinics/staff/invite') {
    $needsAuth = true;
}
if ($staffInviteResend) {
    $needsAuth = true;
}
if ($method === 'GET' && $path === '/api/clinics/staff') {
    $needsAuth = true;
}
if ($staffDeleteUserId !== null) {
    $needsAuth = true;
}

if (!$needsAuth) {
    Response::error('Route not found', 404);
    exit;
}

$user = AuthMiddleware::requireUser($config);
if ($user === null) {
    Response::error('Authentication required', 401);
    exit;
}

try {
    $db = Database::connection();
} catch (Throwable $e) {
    Response::error('Database unavailable', 503);
    exit;
}

if ($path === '/api/appointments') {
    if ($method === 'GET') {
        if (($_GET['status'] ?? '') !== 'upcoming') {
            Response::error('Invalid query', 400);
            exit;
        }
        DashboardController::upcomingAppointments($db, $user['user_id']);
        exit;
    }
    if ($method === 'POST') {
        AppointmentController::create($db, $user);
        exit;
    }
}

if ($method === 'GET' && $path === '/api/clinic/appointments') {
    AppointmentController::listForClinic($db, $user);
    exit;
}

if ($path === '/api/saved-clinics') {
    DashboardController::savedClinics($db, $user['user_id']);
    exit;
}

if ($path === '/api/reviews/user') {
    DashboardController::userReviews($db, $user['user_id']);
    exit;
}

if ($path === '/api/search/recent') {
    DashboardController::recentSearches($db, $user['user_id']);
    exit;
}

if ($path === '/api/clinics/nearby') {
    $lat = isset($_GET['lat']) ? (float) $_GET['lat'] : null;
    $lng = isset($_GET['lng']) ? (float) $_GET['lng'] : null;
    if ($lat === null || $lng === null) {
        Response::error('lat and lng are required', 400);
        exit;
    }
    DashboardController::nearbyClinics($db, $lat, $lng);
    exit;
}

if ($path === '/api/notifications/unread') {
    DashboardController::unreadNotifications($db, $user['user_id']);
    exit;
}

if ($path === '/api/clinics/status') {
    ClinicController::status($user);
    exit;
}

if ($path === '/api/clinics/setup' && $method === 'POST') {
    ClinicController::setup($user);
    exit;
}

if ($method === 'GET' && $path === '/api/clinics/medicines') {
    MedicineController::listInventory($db, $user);
    exit;
}

if ($method === 'POST' && $path === '/api/clinics/medicines') {
    MedicineController::addInventory($db, $user);
    exit;
}

if ($method === 'PUT' && $path === '/api/clinics/medicines/bulk') {
    MedicineController::bulkUpsert($db, $user);
    exit;
}

if ($method === 'PUT' && preg_match('#^/api/clinics/medicines/(\d+)$#', $path, $invMatch)) {
    MedicineController::updateInventory($db, $user, (int) ($invMatch[1] ?? 0));
    exit;
}

if ($method === 'GET' && $path === '/api/medicines/search') {
    MedicineController::searchMedicines($db, $user);
    exit;
}

if ($method === 'POST' && $path === '/api/clinics/staff/invite') {
    StaffController::invite($db, $user);
    exit;
}

if ($staffInviteResend) {
    StaffController::resendInvite($db, $user);
    exit;
}

if ($method === 'GET' && $path === '/api/clinics/staff') {
    StaffController::listStaff($db, $user);
    exit;
}

if ($staffDeleteUserId !== null) {
    StaffController::removeStaff($db, $user, $staffDeleteUserId);
    exit;
}

if ($adminVerifyClinicId !== null) {
    ClinicController::verify($adminVerifyClinicId, $user);
    exit;
}

Response::error('Route not found', 404);
