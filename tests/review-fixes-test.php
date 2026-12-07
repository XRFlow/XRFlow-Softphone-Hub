<?php
/**
 * Caller ID, device choice, DID match, name match, SVG allowlist, enroll order.
 * No FreePBX and no network.
 */
if (!class_exists('FreePBX_Helpers')) {
	class FreePBX_Helpers {}
}
if (!interface_exists('BMO')) {
	interface BMO {}
}

require __DIR__ . '/../Xrflowsoftphone.class.php';

use FreePBX\modules\Xrflowsoftphone;

function xrflow_fail($message) {
	fwrite(STDERR, "FAIL {$message}\n");
	exit(1);
}

$desk = Xrflowsoftphone::callerIdReplacement('Hallie <981005>', 'Hallie', '1005');
if ($desk !== 'Hallie <1005>') {
	xrflow_fail('98 caller id was not rewritten: ' . var_export($desk, true));
}
$xr = Xrflowsoftphone::callerIdReplacement('Counter <971002>', 'Counter', '1002');
if ($xr !== 'Counter <1002>') {
	xrflow_fail('97 caller id was not rewritten: ' . var_export($xr, true));
}
$sangoma = Xrflowsoftphone::callerIdReplacement('Desk <991013>', '', '1013');
if ($sangoma !== '1013 <1013>') {
	xrflow_fail('99 caller id was not rewritten to the extension: ' . var_export($sangoma, true));
}
if (Xrflowsoftphone::callerIdReplacement('Hallie <1005>', 'Hallie', '1005') !== null) {
	xrflow_fail('desk caller id should stay');
}
if (Xrflowsoftphone::callerIdReplacement('Office <13606961861>', 'Office', '1005') !== null) {
	xrflow_fail('outside caller id should stay');
}
if (Xrflowsoftphone::callerIdReplacement('Hallie', 'Hallie', '1005') !== null) {
	xrflow_fail('caller id without brackets should stay');
}

if (Xrflowsoftphone::softphoneIdToUse('1005', true) !== '971005') {
	xrflow_fail('existing 97 device was not selected');
}
if (Xrflowsoftphone::softphoneIdToUse('1005', false) !== '') {
	xrflow_fail('missing 97 must be created, not replaced by 98');
}
if (Xrflowsoftphone::softphoneIdToUse('1005', false) === '981005') {
	xrflow_fail('98 must not be the softphone device');
}

if (!Xrflowsoftphone::smsNumbersMatch('5551112222', '15551112222')) {
	xrflow_fail('10-digit and leading-1 forms must match');
}
if (!Xrflowsoftphone::smsNumbersMatch('+1 (555) 111-2222', '5551112222')) {
	xrflow_fail('punctuation must be ignored for equal numbers');
}
if (Xrflowsoftphone::smsNumbersMatch('9995551112222', '5551112222')) {
	xrflow_fail('a longer number must not match on its last 10 digits');
}
if (Xrflowsoftphone::smsNumbersMatch('5551112222', '5551112223')) {
	xrflow_fail('different numbers matched');
}

if (!Xrflowsoftphone::profileNameMatches('Ada Lovelace', 'ada lovelace')) {
	xrflow_fail('exact full name should match');
}
if (Xrflowsoftphone::profileNameMatches('Ada', 'Ada Lovelace')) {
	xrflow_fail('a partial name must not match');
}
if (Xrflowsoftphone::profileNameMatches('Ada Lovelace Smith', 'Ada Lovelace')) {
	xrflow_fail('a longer name must not match');
}

if (Xrflowsoftphone::redeemDecision(false, false) !== 'redeem_failed') {
	xrflow_fail('a failed payload must leave the token unused');
}
if (Xrflowsoftphone::redeemDecision(true, false) !== 'token_used') {
	xrflow_fail('a lost update must not return the payload');
}
if (Xrflowsoftphone::redeemDecision(true, true) !== 'ok') {
	xrflow_fail('payload then winning update should redeem');
}

$okSvg = '<svg viewBox="0 0 10 10"><path d="M0 0"/></svg>';
if (!Xrflowsoftphone::corporateSvgAllowed($okSvg)) {
	xrflow_fail('a square path svg should be allowed');
}
foreach ([
	'<svg><script></script></svg>',
	'<svg><foreignObject/></svg>',
	'<svg><iframe></iframe></svg>',
	'<svg><path onclick="alert(1)"/></svg>',
	'<svg onmouseover="alert(1)"><path/></svg>',
	'<svg><path attributeName="onbegin"/></svg>',
	'<svg><blink/></svg>',
	'<svg><a href="javascript:alert(1)"><path/></svg>',
] as $bad) {
	if (Xrflowsoftphone::corporateSvgAllowed($bad)) {
		xrflow_fail('unsafe svg was allowed: ' . $bad);
	}
}

echo "ok\n";
