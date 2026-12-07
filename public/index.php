<?php
/**
 * Public Hub REST front controller.
 *
 * Copyright (C) 2026 XRFlow
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Apache alias (packaging/apache/xrflow-softphone-hub.conf):
 *   Alias /xrflow-hub /var/www/html/admin/modules/xrflowsoftphone/public
 *   FallbackResource /xrflow-hub/index.php
 */
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$bootstrap_settings = [
	'freepbx_auth' => false,
];
$restrict_mods = [
	'xrflowsoftphone' => true,
	'core' => true,
	'userman' => true,
	'ucp' => true,
	'voicemail' => true,
	'sms' => true,
	'manager' => true,
	'api' => true,
];

$bootstrap = '/etc/freepbx.conf';
if (!is_readable($bootstrap)) {
	http_response_code(503);
	echo json_encode(['error' => 'freepbx_unavailable']);
	exit;
}

include $bootstrap;

$hub = null;
try {
	$hub = \FreePBX::create()->Xrflowsoftphone();
} catch (Throwable $e) {
	try {
		require_once dirname(__DIR__) . '/Xrflowsoftphone.class.php';
		$hub = new \FreePBX\modules\Xrflowsoftphone(\FreePBX::create());
	} catch (Throwable $e2) {
		http_response_code(503);
		echo json_encode(['error' => 'module_unavailable']);
		exit;
	}
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$path = preg_replace('#^/xrflow-hub#', '', (string) $path);
$path = '/' . ltrim((string) $path, '/');
if ($path === '/index.php') {
	$path = '/';
}

if ($path === '/v1/health' || $path === '/health' || $path === '/') {
	$st = $hub->hubStatus();
	echo json_encode([
		'ok' => true,
		'module' => 'xrflowsoftphone',
		'license' => 'GPLv3+',
		'free' => true,
		'api_allowed' => true,
		'reason' => $st['reason'] ?? 'free',
	]);
	exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$sendRedeem = static function ($hub, $token, $credentialMode = 'legacy') {
	$result = $hub->redeemEnrollToken($token, $credentialMode);
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['error' => $result['error'] ?? 'redeem_failed']);
		exit;
	}
	echo json_encode($result['payload']);
	exit;
};

if ($method === 'POST' && preg_match('#^/v1/enroll/redeem/?$#', $path)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	$token = is_array($data) ? (string) ($data['token'] ?? '') : '';
	if ($token === '' && isset($_POST['token'])) {
		$token = (string) $_POST['token'];
	}
	$mode = is_array($data) ? (string) ($data['credentialMode'] ?? '') : '';
	$sendRedeem($hub, $token, $mode === 'device' ? 'device' : 'legacy');
}

// The raw token stays in this path until a desktop release posts it to /v1/enroll/redeem.
// README and the installed desktop open this URL, so GET still returns the payload.
// HEAD must not redeem. The token is not written to the log.
if (preg_match('#^/enroll/([0-9a-f]{32})/?$#', $path, $m)) {
	if ($method === 'HEAD') {
		http_response_code(200);
		header('Content-Length: 0');
		exit;
	}
	if ($method === 'GET') {
		$sendRedeem($hub, $m[1]);
	}
	http_response_code(405);
	exit;
}

if ($method === 'POST' && preg_match('#^/v1/branding/?$#', $path)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	if (!is_array($data)) {
		$data = $_POST;
	}
	$result = $hub->corporateLogoForDesk(
		(string) ($data['extension'] ?? ''),
		(string) ($data['secret'] ?? '')
	);
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['error' => $result['error'] ?? 'branding_failed']);
		exit;
	}
	unset($result['ok'], $result['http'], $result['error']);
	echo json_encode(array_merge(['ok' => true], $result));
	exit;
}

if ($method === 'POST' && preg_match('#^/v1/heartbeat/?$#', $path)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	if (!is_array($data)) {
		$data = $_POST;
	}
	$result = $hub->recordHeartbeat(
		(string) ($data['extension'] ?? ''),
		(string) ($data['secret'] ?? ''),
		$data
	);
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['error' => $result['error'] ?? 'heartbeat_failed']);
		exit;
	}
	echo json_encode(['ok' => true]);
	exit;
}

if ($method === 'POST' && preg_match('#^/v1/user-profile/?$#', $path)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	if (!is_array($data)) {
		$data = $_POST;
	}
	$result = $hub->userProfile(
		(string) ($data['extension'] ?? ''),
		(string) ($data['secret'] ?? ''),
		(string) ($data['name'] ?? '')
	);
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['error' => $result['error'] ?? 'profile_failed']);
		exit;
	}
	echo json_encode([
		'ok' => true,
		'extension' => $result['extension'] ?? '',
		'user_extension' => $result['user_extension'] ?? '',
		'email' => $result['email'] ?? '',
		'name' => $result['name'] ?? '',
	]);
	exit;
}

if ($method === 'POST' && preg_match('#^/v1/directory-avatars/?$#', $path)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	if (!is_array($data)) {
		$data = $_POST;
	}
	$result = $hub->directoryAvatars(
		(string) ($data['extension'] ?? ''),
		(string) ($data['secret'] ?? '')
	);
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['error' => $result['error'] ?? 'avatars_failed']);
		exit;
	}
	$json = json_encode(
		[
			'ok' => true,
			'users' => $result['users'] ?? [],
		],
		JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
	);
	if ($json === false) {
		http_response_code(500);
		echo json_encode(['error' => 'encode_failed']);
		exit;
	}
	echo $json;
	exit;
}

if ($method === 'POST' && preg_match('#^/v1/sms/(dids|threads|messages|send)/?$#', $path, $smsMatch)) {
	$rawBody = file_get_contents('php://input');
	$data = json_decode((string) $rawBody, true);
	if (!is_array($data)) {
		$data = $_POST;
	}
	$extension = (string) ($data['extension'] ?? '');
	$secret = (string) ($data['secret'] ?? '');
	$action = $smsMatch[1];
	if ($action === 'dids') {
		$result = $hub->smsDids($extension, $secret);
	} elseif ($action === 'threads') {
		$result = $hub->smsThreads($extension, $secret);
	} elseif ($action === 'messages') {
		$result = $hub->smsMessages($extension, $secret, (string) ($data['with'] ?? ''));
	} else {
		$result = $hub->smsSend(
			$extension,
			$secret,
			(string) ($data['from'] ?? ''),
			(string) ($data['to'] ?? ''),
			(string) ($data['message'] ?? $data['body'] ?? '')
		);
	}
	if (empty($result['ok'])) {
		http_response_code((int) ($result['http'] ?? 400));
		echo json_encode(['ok' => false, 'error' => $result['error'] ?? 'sms_failed']);
		exit;
	}
	unset($result['http'], $result['error']);
	$json = json_encode($result, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
	if ($json === false) {
		http_response_code(500);
		echo json_encode(['ok' => false, 'error' => 'encode_failed']);
		exit;
	}
	echo $json;
	exit;
}

http_response_code(404);
echo json_encode([
	'error' => 'not_found',
	'path' => $path,
]);
