<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/lib/grants.php';
require_once dirname(__DIR__).'/lib/organizational-sources.php';
require_once dirname(__DIR__,2).'/auth.php';
require_once dirname(__DIR__,2).'/sku-auth.php';
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');
$e=static fn(mixed $v): string=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
$message='';$error='';$ready=false;
try {
    JenangMcp\requireHttps();$c=JenangMcp\config();$ready=true;
    if(!JenangMcp\rateLimit($c,'connection_settings',40))JenangMcp\jsonResponse(['error'=>'rate_limited'],429);
    jg_admin_start_session();
    $method=$_SERVER['REQUEST_METHOD'] ?? 'GET';
    if(!in_array($method,['GET','POST'],true)){http_response_code(405);exit;}
    if($method==='POST'){
        if(($_SERVER['HTTP_ORIGIN'] ?? '')!==$c['base_url'] || !is_string($_POST['csrf'] ?? null) || !hash_equals(jg_admin_csrf_token(),$_POST['csrf']))throw new InvalidArgumentException('Expired or invalid form. Reload Settings.');
        $action=$_POST['action'] ?? '';
        if($action==='login'){
            if(!JenangMcp\rateLimit($c,'connection_login',10))JenangMcp\jsonResponse(['error'=>'rate_limited'],429);
            if(!is_string($_POST['code'] ?? null)||!jg_admin_attempt_login($_POST['code']))throw new InvalidArgumentException('Sign-in failed.');
            $message='Signed in. Review the capabilities before approving.';
        } else {
            if(!jg_admin_is_authenticated())throw new InvalidArgumentException('Sign in first.');
            if(!JenangMcp\rateLimit($c,'connection_owner_confirmation',5))JenangMcp\jsonResponse(['error'=>'rate_limited'],429);
            if(!is_string($_POST['owner_password'] ?? null)||!jg_sku_password_confirmed($_POST['owner_password'])){
                JenangMcp\state($c,function(array &$s) use($c): void {JenangMcp\audit($s,'owner_grant','confirmation_failed',$c['subject']);});
                throw new InvalidArgumentException('That password is not right.');
            }
            if(($_POST['confirm'] ?? '')!=='yes')throw new InvalidArgumentException('Confirm the selected action.');
            if($action==='approve'){
                $selected=$_POST['scopes'] ?? [];
                if(!is_array($selected))throw new InvalidArgumentException('Invalid capability selection.');
                $recipients=JenangMcp\ownerAllocationNamesFromForm($_POST);
                JenangMcp\approveOwnerGrant($c,$selected,$recipients);
                $message='Owner approval saved. Reconnect Jenang Gemi in your assistant and complete its consent screen. Previous tokens were invalidated; no credentials were created here.';
            } elseif($action==='revoke'){
                JenangMcp\revokeOwnerGrant($c);
                $message='Connection revoked. All existing access tokens, refresh tokens and pending codes for this connection are invalid.';
            } elseif($action==='organizational_sources'||$action==='revoke_organizational_sources'){
                $sources=$action==='revoke_organizational_sources'?[]:($_POST['organizational_sources']??[]);
                if(!is_array($sources))throw new InvalidArgumentException('Invalid diagnostic source selection.');
                JenangMcp\updateOrganizationalSources($c,$sources);
                $message=$sources===[]?'Organizational diagnostic access revoked. Existing account-scoped reporting is unchanged.':'Selected organizational diagnostic sources approved for this connection. No tokens or OAuth scopes were changed; source availability is checked separately.';
            } else throw new InvalidArgumentException('Unsupported action.');
            // Prevent replay of an owner confirmation form.
            $_SESSION['jg_admin_csrf_token']=bin2hex(random_bytes(32));
            $c=JenangMcp\withOwnerGrant($c);
        }
    }
} catch(InvalidArgumentException $ex){http_response_code(400);$error=$ex->getMessage();}
catch(Throwable){http_response_code(503);$ready=false;$error='Assistant connection settings are unavailable. No approval was recorded.';}
$authenticated=$ready&&jg_admin_is_authenticated();$csrf=$ready?jg_admin_csrf_token():'';
$grant=$c['_owner_grant'] ?? null;
$details=$authenticated?JenangMcp\state($c,function(array &$s) use($c): array {
    $notes=$s['report_notes'][JenangMcp\ownerGrantKey($c)] ?? [];krsort($notes);
    $audit=array_filter($s['audit'],fn($r)=>($r['subject'] ?? '')===$c['subject']);
    return ['notes'=>array_slice($notes,0,12),'audit'=>array_slice(array_reverse($audit),0,30)];
}):['notes'=>[],'audit'=>[]];
if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
$labels=[JenangMcp\SCOPE=>'Read product sales within the existing configured account and brand scope',JenangMcp\TABLE_SCOPE=>'Read dashboard business tables across configured brands, accounts and partners',JenangMcp\FINANCE_SCOPE=>'Read computed business P&L and allocations for the exact recipient and category names below',JenangMcp\NOTES_SCOPE=>'Read and write monthly report notes for this connection'];
// Display only (4.0 board): a short title and one line per capability, short diagnostic names, Jakarta times.
$capabilityCopy=[JenangMcp\SCOPE=>['Product sales','Read sales within the configured accounts and brands'],JenangMcp\TABLE_SCOPE=>['Business tables','Read dashboard tables across brands, accounts and partners'],JenangMcp\FINANCE_SCOPE=>['P&L and allocations','Read computed P&L and allocations for the names listed below'],JenangMcp\NOTES_SCOPE=>['Report notes','Read and write monthly notes for this connection']];
$sourceTitles=['marketplace_sync_runs'=>'Marketplace sync runs and counts','marketplace_fulfillment_runtime'=>'Fulfillment worker heartbeats'];
$when=static function(mixed $value, string $format): string { try { return (new DateTimeImmutable((string)$value))->setTimezone(new DateTimeZone('Asia/Jakarta'))->format($format); } catch(Throwable) { return (string)$value; } };
$monthLabel=static fn(string $month): string => preg_match('/^(\d{4})-(\d{2})$/',$month,$m) ? date('F Y',mktime(0,0,0,(int)$m[2],1,(int)$m[1])) : $month;
$humanize=static fn(string $value): string => ucfirst(str_replace(['_',':'],[' ',' · '],$value));
// Recent activity in plain words (the board's "Token refreshed · Rotated on use"); unknown events fall back to their raw names.
$activity=static function(string $action,string $outcome) use($humanize): array {
    [$kind,$subject]=array_pad(explode(':',$action,2),2,'');
    $words=static fn(string $v): string => strtolower(str_replace(['_','-'],' ',$v));
    $month=static function(string $v): string { $d=DateTimeImmutable::createFromFormat('!Y-m',$v); return $d?$d->format('F Y'):$v; };
    $map=[
        'owner_grant'=>['approved'=>['Capabilities approved','By the owner'],'confirmation_failed'=>['Owner confirmation failed','Wrong owner password, nothing changed'],'revoked'=>['Access revoked','Every token ended']],
        'consent'=>['approved'=>['Assistant connected','Consent given']],
        'refresh'=>['rotated'=>['Token refreshed','Rotated on use'],'invalid_grant'=>['Token refresh refused','The refresh token was not valid'],'replay_revoked'=>['Old token reused','Every token was revoked to be safe']],
        'revoke'=>['processed'=>['Tokens revoked','The assistant signed out']],
        'token'=>['issued'=>['Token issued','Access lasts 15 minutes'],'invalid_client'=>['Token request refused','Unknown client'],'invalid_grant'=>['Token request refused','Invalid or expired code']],
        'request'=>['denied'=>['Request denied','Not allowed for this connection']],
    ];
    if(isset($map[$kind][$outcome])) return $map[$kind][$outcome];
    if($kind==='report_note') return [$outcome==='saved'?'Report note saved':'Report note · '.$words($outcome),$month($subject)];
    if($kind==='organizational_source') return [['approved'=>'Diagnostic source approved','revoked'=>'Diagnostic source revoked','read'=>'Read '.$words($subject)][$outcome] ?? ucfirst($words($subject)),$outcome==='read'?'Organization-wide diagnostics':ucfirst($words($subject))];
    if($kind==='tools/call') return ['Read '.$words($subject),$outcome==='failed'?'Failed':'Answered'];
    if($outcome==='rate_limited') return ['Too many requests',ucfirst($words($action))];
    return [$humanize($action),$humanize($outcome)];
};
$theme=($_COOKIE['jg-admin-theme'] ?? '')==='light'?'light':'dark';
?>
<!doctype html><html lang="en" data-theme="<?= $theme ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Assistant connection · Jenang Gemi</title><link rel="stylesheet" href="connection.css"></head><body>
<header class="bar"><a class="back" href="../../dashboard/?view=settings"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M19 12H5M11 18l-6-6 6-6"/></svg>Settings</a><h1>Assistant connection</h1><?php if($authenticated): ?><span class="who">Signed in · Jenang Gemi</span><?php endif ?></header>
<main class="<?= $authenticated?'grid':'solo' ?>">
<?php if($error||$message): ?><div class="notices"><?php if($error): ?><p role="alert" class="notice is-error"><?= $e($error) ?></p><?php endif ?><?php if($message): ?><p role="status" class="notice"><?= $e($message) ?></p><?php endif ?></div><?php endif ?>
<?php if($ready&&!$authenticated&&JgStaffPass::mode()==='on'): ?>
<section class="card"><div class="head"><h2>Sign in to review access</h2><p><a href="/accounts/sign-in/?next=/assistant/settings/">Sign in with your account</a> to see and change what the assistant can read.</p></div></section>
<?php elseif($ready&&!$authenticated): ?>
<section class="card"><div class="head"><h2>Sign in to review access</h2><p>Use the dashboard security code to see and change what the assistant can read.</p></div><form method="post" class="stack"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="login"><label class="field"><span class="sr">Dashboard security code</span><input type="password" name="code" required autocomplete="current-password" placeholder="Dashboard security code"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg></label><div class="actions"><button class="primary">Sign in</button></div></form></section>
<?php elseif($authenticated): ?>
<div class="col">
<section class="card"><div class="head"><h2>Capabilities</h2><p>Only ticked capabilities are available. Report notes are annotations; they never change entries, rules, orders or payments.</p></div>
<form method="post" class="stack caps-form"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
<div class="checks"><?php foreach(JenangMcp\availableOwnerScopes($c) as $scope): [$title,$sub]=$capabilityCopy[$scope] ?? [$labels[$scope] ?? $scope,'']; ?><label class="check<?= $scope===JenangMcp\FINANCE_SCOPE?' is-finance':'' ?>"><input type="checkbox" name="scopes[]" value="<?= $e($scope) ?>" <?= in_array($scope,$grant['scopes'] ?? [],true)?'checked':'' ?>><i aria-hidden="true"></i><span><strong><?= $e($title) ?></strong><?php if($sub!==''): ?><small><?= $e($sub) ?></small><?php endif ?></span></label><?php endforeach ?></div>
<label class="recipients"><span class="lab">Allocation recipients and categories <em>· one per line, up to 100</em></span><textarea name="allocation_recipients" rows="4" maxlength="12099"><?= $e(implode("\n",$grant['recipients'] ?? ['Branch'])) ?></textarea><small>Copy names exactly from the saved allocation tree. A group does not include its children, and renamed categories are not added for you.</small></label>
<div class="confirm"><label class="field"><span class="sr"><?php echo jg_sku_password_label(); ?></span><input name="owner_password" required type="text" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" data-lpignore="true" data-1p-ignore style="-webkit-text-security:disc" placeholder="<?php echo jg_sku_password_label(); ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg></label>
<label class="check is-plain"><input type="checkbox" name="confirm" value="yes" required><i aria-hidden="true"></i><span>I personally approve these capabilities until I revoke them</span></label>
<div class="actions"><button class="primary approve" name="action" value="approve">Approve <span class="count" aria-hidden="true"></span><span class="sr">the ticked</span> capabilities</button><button class="danger" name="action" value="revoke">Revoke all access</button></div></div></form></section>
<?php if($grant&&(JenangMcp\organizationalSourceApprovalEnabled($c)||!empty($grant['organizational_sources']))): ?>
<section class="card"><div class="head"><h2>Organization-wide diagnostics</h2><p>Status, counts, timestamps and heartbeat age across every stored account, including retired or unlisted accounts. No raw errors, people or credentials. Ends when the main approval is replaced or revoked.</p></div>
<form method="post" class="stack"><input type="hidden" name="csrf" value="<?= $e($csrf) ?>">
<div class="checks"><?php foreach(JenangMcp\organizationalSourceDefinitions() as $source=>$label): $binding=$grant['organizational_sources'][$source]??null;$active=$binding&&empty($binding['revoked_at'])&&($binding['grant_id']??null)===$grant['id']; ?>
<label class="check is-row" title="<?= $e($label) ?>"><input type="checkbox" name="organizational_sources[]" value="<?= $e($source) ?>" <?= $active?'checked':'' ?> <?= JenangMcp\organizationalSourceApprovalEnabled($c)?'':'disabled' ?>><i aria-hidden="true"></i><span><?= $e($sourceTitles[$source] ?? $label) ?></span><b class="<?= $active?'is-on':'' ?>"><?= $active?'Approved':'Off' ?></b></label>
<?php endforeach ?></div>
<div class="confirm"><label class="field"><span class="sr"><?php echo jg_sku_password_label(); ?></span><input name="owner_password" required type="text" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" data-lpignore="true" data-1p-ignore style="-webkit-text-security:disc" placeholder="<?php echo jg_sku_password_label(); ?>"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M7 10.5h10a2 2 0 0 1 2 2V18a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-5.5a2 2 0 0 1 2-2zM8.5 10.5V8a3.5 3.5 0 0 1 7 0v2.5"/></svg></label>
<label class="check is-plain"><input type="checkbox" name="confirm" value="yes" required><i aria-hidden="true"></i><span>I personally approve the ticked sources</span></label>
<div class="actions"><?php if(JenangMcp\organizationalSourceApprovalEnabled($c)): ?><button class="secondary" name="action" value="organizational_sources">Save diagnostic access</button><?php endif ?><button class="danger" name="action" value="revoke_organizational_sources">Revoke diagnostics</button></div></div></form></section>
<?php endif ?>
</div>
<div class="col">
<section class="card"><div class="head row"><h2><?= $grant?'Owner-approved':(!empty($c['_owner_managed'])?'Connection revoked':'Review assistant access') ?></h2><span class="state<?= $grant?' is-on':(!empty($c['_owner_managed'])?' is-off':'') ?>"><i aria-hidden="true"></i><?= $grant?'Active':(!empty($c['_owner_managed'])?'Revoked':'Not approved') ?></span></div>
<dl class="kv"><dt>Assistant</dt><dd class="mono"><?= $e($c['subject']) ?></dd>
<dt>Approved</dt><dd><?= $grant?$e($when($grant['approved_at'],'j M Y, H.i').' WIB'):(!empty($c['_owner_managed'])?'Blocked until you approve again':'Existing access stays as it is until you approve or revoke') ?></dd>
<dt>Tokens</dt><dd class="muted">Access lasts 15 minutes. Refresh rotates on use and lapses after 30 idle days.</dd></dl>
<p class="foot">Approving again replaces every token, so reconnect the assistant afterwards. This page never creates credentials.</p></section>
<section class="card"><div class="head row is-baseline"><h2>Monthly report notes</h2><span class="muted-label">Not verified records</span></div><?php if(!$details['notes']): ?><p class="empty">No notes saved.</p><?php endif ?><?php foreach($details['notes'] as $note): ?><article class="note"><span class="note-head"><b><?= $e($monthLabel((string)$note['month'])) ?></b>revision <?= $e($note['revision']) ?></span><span class="note-text"><?= $e($note['text']) ?></span></article><?php endforeach ?></section>
<section class="card"><div class="head row is-baseline"><h2>Recent activity</h2><span class="muted-label">Kept 180 days</span></div><?php if(!$details['audit']): ?><p class="empty">No recorded activity.</p><?php endif ?><?php foreach($details['audit'] as $event): $outcome=(string)($event['outcome'] ?? ''); $bad=(bool)preg_match('/fail|invalid|denied|replay|rate_limited/',$outcome); ?><div class="event<?= $bad?' is-bad':'' ?>"><time class="mono"><?= $e($when($event['at'] ?? '','d M H.i')) ?></time><?php [$what,$detail]=$activity((string)($event['action'] ?? ''),$outcome); ?><span><?= $e($what) ?><small><?= $e($detail) ?></small></span></div><?php endforeach ?></section>
</div>
<?php endif ?></main></body></html>
