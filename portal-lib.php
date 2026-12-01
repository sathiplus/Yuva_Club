<?php
declare(strict_types=1);

require_once __DIR__ . '/backend/config.php';
require_once __DIR__ . '/backend/database.php';
require_once __DIR__ . '/backend/authentication/PortalRepository.php';
require_once __DIR__ . '/backend/authentication/PortalCompatibilityAdapter.php';
require_once __DIR__ . '/backend/authentication/StudentApprovalResolver.php';
require_once __DIR__ . '/backend/authentication/StudentAuthentication.php';
require_once __DIR__ . '/backend/authentication/ParentAuthentication.php';
require_once __DIR__ . '/backend/authentication/AuthenticationService.php';
require_once __DIR__ . '/backend/authentication/LoginThrottle.php';
require_once __DIR__ . '/backend/authentication/StudentLoginWorkflow.php';
require_once __DIR__ . '/backend/authentication/ParentLoginWorkflow.php';
require_once __DIR__ . '/backend/authentication/ParentCredentialService.php';
require_once __DIR__ . '/backend/authentication/StudentCredentialService.php';
require_once __DIR__ . '/backend/ai/AiProvider.php';
require_once __DIR__ . '/backend/ai/DocumentAwareAiProvider.php';
require_once __DIR__ . '/backend/ai/AiReviewStore.php';
require_once __DIR__ . '/backend/ai/AiPromptCatalog.php';
require_once __DIR__ . '/backend/ai/AiReviewValidator.php';
require_once __DIR__ . '/backend/ai/AiReviewState.php';
require_once __DIR__ . '/backend/ai/AiReviewRepository.php';
require_once __DIR__ . '/backend/ai/SqlAiReviewRepository.php';
require_once __DIR__ . '/backend/ai/OpenAiResponsesProvider.php';
require_once __DIR__ . '/backend/ai/AiMentorService.php';
require_once __DIR__ . '/backend/ai/QuickChallengeScoring.php';
require_once __DIR__ . '/backend/submission/ResearchDocument.php';
require_once __DIR__ . '/backend/submission/DocumentResolutionException.php';
require_once __DIR__ . '/backend/submission/OfficeContainerValidator.php';
require_once __DIR__ . '/backend/submission/ResearchUploadValidator.php';
require_once __DIR__ . '/backend/submission/ResearchDocumentResolver.php';
require_once __DIR__ . '/backend/submission/ResearchSubmissionState.php';
require_once __DIR__ . '/backend/delivery/MediaTranscriptionProvider.php';
require_once __DIR__ . '/backend/delivery/PresentationTranscript.php';
require_once __DIR__ . '/backend/delivery/MediaUploadValidator.php';
require_once __DIR__ . '/backend/delivery/OpenAiTranscriptionProvider.php';
require_once __DIR__ . '/backend/delivery/DeliveryMetricsCalculator.php';
require_once __DIR__ . '/backend/delivery/DeliveryReviewValidator.php';
require_once __DIR__ . '/backend/delivery/DeliveryPromptCatalog.php';
require_once __DIR__ . '/backend/delivery/PresentationMedia.php';
require_once __DIR__ . '/backend/delivery/DeliveryCoachingProvider.php';
require_once __DIR__ . '/backend/delivery/OpenAiDeliveryCoachingProvider.php';
require_once __DIR__ . '/backend/delivery/DeliveryReviewService.php';
require_once __DIR__ . '/backend/delivery/SqlDeliveryReviewRepository.php';
require_once __DIR__ . '/backend/delivery/PresentationMediaResolver.php';
require_once __DIR__ . '/backend/delivery/MediaConsentStore.php';
require_once __DIR__ . '/backend/delivery/MediaConsentService.php';
require_once __DIR__ . '/backend/delivery/SqlMediaConsentRepository.php';
require_once __DIR__ . '/backend/delivery/PresentationMediaManager.php';
require_once __DIR__ . '/backend/delivery/MediaRetentionService.php';
require_once __DIR__ . '/backend/identity/PublicIdentityStore.php';
require_once __DIR__ . '/backend/identity/PublicIdentityValidator.php';
require_once __DIR__ . '/backend/identity/PublicStudentIdentity.php';
require_once __DIR__ . '/backend/identity/PublicIdentityService.php';
require_once __DIR__ . '/backend/identity/SqlPublicIdentityRepository.php';

$configuredAppUrl = app_url();
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? '') === '443')
    || parse_url($configuredAppUrl, PHP_URL_SCHEME) === 'https';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'domain' => '',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_start();

const YUVA_ADMIN_SALT = 'yuva-club-admin-v1';
const YUVA_PLATFORM_ADMIN_EMAIL = 'admin@yuvaclub.app';
const YUVA_ADMIN_EMAIL = YUVA_PLATFORM_ADMIN_EMAIL;
const YUVA_ADMIN_PASSWORD_HASH = '8028e3a1b67db0e8f715a09c54f460c6449f1f091f065a28be74e6879b5b78b3';
const YUVA_ROLE_MASTER_ADMIN = 'MasterAdmin';
const YUVA_ROLE_ORGANIZATION_ADMIN = 'OrganizationAdmin';
const YUVA_ROLE_PARENT = 'Parent';
const YUVA_ROLE_STUDENT = 'Student';
const YUVA_PLATFORM_ORGANIZATION_ID = 'platform';
const YUVA_PARENT_SESSION_TTL_SECONDS = 7200;
const YUVA_ADMIN_SESSION_TTL_SECONDS = 7200;

require_once __DIR__ . '/backend/organization-membership.php';
require_once __DIR__ . '/backend/leadership.php';
require_once __DIR__ . '/backend/presentation-verification.php';
require_once __DIR__ . '/backend/competition.php';
require_once __DIR__ . '/backend/quick-challenge.php';
require_once __DIR__ . '/backend/quick-challenge-evaluation.php';
require_once __DIR__ . '/backend/growth-profile.php';
require_once __DIR__ . '/backend/subscription-entitlement.php';

function subscription_entitlement_service(): SubscriptionEntitlementService {
    static $service=null;
    return $service ??= new SubscriptionEntitlementService(Database::connection());
}

function competition_foundation_service(): CompetitionFoundationService {
    return new CompetitionFoundationService(Database::connection());
}

function quick_challenge_service(): QuickChallengeService {
    return new QuickChallengeService(Database::connection());
}

function quick_challenge_evaluation_service(?\YuvaClub\AI\AiProvider $provider=null): QuickChallengeEvaluationService {
    $provider??=new \YuvaClub\AI\OpenAiResponsesProvider(openai_api_key(),openai_model_name());
    return new QuickChallengeEvaluationService(Database::connection(),$provider,new \YuvaClub\AI\QuickChallengePromptCatalog(),new \YuvaClub\AI\QuickChallengeScoreValidator(),static fn(string $yuvaId,string $feature):bool=>subscription_entitlement_service()->hasFeature($yuvaId,$feature));
}

function growth_profile_service(): GrowthProfileService {
    return new GrowthProfileService(Database::connection());
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function public_identity_service(): \YuvaClub\Identity\PublicIdentityService {
    return new \YuvaClub\Identity\PublicIdentityService(
        new \YuvaClub\Identity\SqlPublicIdentityRepository(Database::connection())
    );
}

function public_student_identity(string $yuvaId): array {
    $yuvaId = normalize_yuva_id($yuvaId);
    $fallback = \YuvaClub\Identity\PublicStudentIdentity::view(['yuva_id' => $yuvaId]);
    if ($yuvaId === '' || !database_settings_present() || !db_is_sqlsrv()) return $fallback;
    try { return public_identity_service()->find($yuvaId); }
    catch (Throwable $error) {
        error_log('YUVA public identity lookup failed correlation=' . bin2hex(random_bytes(12)) . ' exception_type=' . get_class($error));
        return $fallback;
    }
}

function portal_path(string $name): string {
    if (array_key_exists($name, mutable_path_definitions())) {
        return mutable_runtime_path($name);
    }

    return __DIR__ . DIRECTORY_SEPARATOR . $name;
}

function ensure_portal_dirs(): void {
    foreach (['portal-data', 'portal-uploads'] as $dir) {
        $path = portal_path($dir);
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }
        $htaccess = $path . DIRECTORY_SEPARATOR . '.htaccess';
        if (!file_exists($htaccess)) {
            file_put_contents($htaccess, "Deny from all\n");
        }
    }
}

function redirect_to(string $url): never {
    header('Location: ' . $url);
    exit;
}

function clean_text(string $value): string {
    $value = trim($value);
    $value = str_replace(["\r", "\n"], ' ', $value);
    return preg_replace('/\s+/', ' ', $value) ?? '';
}

function display_eastern_time(?string $timestamp): string {
    $timestamp = clean_text((string) $timestamp);
    if ($timestamp === '') {
        return '';
    }

    try {
        $date = new DateTimeImmutable($timestamp);
        return $date
            ->setTimezone(new DateTimeZone('America/New_York'))
            ->format('M j, Y g:i A T');
    } catch (Exception) {
        return $timestamp;
    }
}

function normalize_yuva_id(string $value): string {
    $value = strtoupper(clean_text($value));
    if (preg_match('/^YC-?(\d{4})-?(\d+)$/', $value, $matches) === 1) {
        return sprintf('YC%s%03d', $matches[1], (int) $matches[2]);
    }
    return str_replace('-', '', $value);
}

function read_json_file(string $file, array $default = []): array {
    ensure_portal_dirs();
    if (!file_exists($file)) {
        return $default;
    }
    $raw = file_get_contents($file);
    if ($raw === false || trim($raw) === '') {
        return $default;
    }
    $data = json_decode($raw, true);
    return is_array($data) ? $data : $default;
}

function write_json_file(string $file, array $data): void {
    ensure_portal_dirs();
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT), LOCK_EX);
}

function portal_records_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'student-records.json';
}

function topic_selections_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'topic-selections.json';
}

function research_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'research-submissions.json';
}

function ai_reviews_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'ai-reviews.json';
}

function hub_settings_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'hub-settings.json';
}

function student_accounts_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'student-accounts.json';
}

function login_attempts_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'login-attempts.json';
}

function demo_requests_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-demo-requests.jsonl';
}

function demo_request_attempts_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-demo-attempts.json';
}

function demo_request_decisions_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-demo-request-decisions.json';
}

function demo_request_notification_email(): string {
    $configured = normalize_email((string) (getenv('YUVA_DEMO_NOTIFICATION_EMAIL') ?: ''));
    return filter_var($configured, FILTER_VALIDATE_EMAIL) ? $configured : yuva_email_reply_to_address();
}

/** @return array<string, string> */
function demo_request_values(array $source): array {
    $fields = ['organization_name', 'organization_type', 'contact_name', 'email', 'phone',
        'city_state', 'student_count', 'student_age_range', 'program_interest',
        'preferred_contact_time', 'message'];
    $values = [];
    foreach ($fields as $field) {
        $values[$field] = clean_text(is_scalar($source[$field] ?? null) ? (string) $source[$field] : '');
    }
    $values['email'] = normalize_email($values['email']);
    return $values;
}

function demo_request_validation_error(array $values): string {
    foreach (['organization_name', 'organization_type', 'contact_name', 'email', 'city_state',
        'student_count', 'student_age_range', 'program_interest', 'preferred_contact_time'] as $required) {
        if (trim((string) ($values[$required] ?? '')) === '') {
            return 'Please complete every required field.';
        }
    }
    if (!filter_var((string) ($values['email'] ?? ''), FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }
    foreach ($values as $value) {
        if (strlen((string) $value) > 2000) {
            return 'One or more responses are too long.';
        }
    }
    return '';
}

function demo_request_rate_limited(string $networkCategory, int $now = 0): bool {
    $now = $now > 0 ? $now : time();
    $key = hash('sha256', $networkCategory);
    $attempts = read_json_file(demo_request_attempts_file(), []);
    $recent = array_values(array_filter(is_array($attempts[$key] ?? null) ? $attempts[$key] : [],
        static fn($timestamp): bool => is_int($timestamp) && $timestamp >= ($now - 3600)));
    if (count($recent) >= 5) {
        return true;
    }
    $recent[] = $now;
    $attempts[$key] = $recent;
    write_json_file(demo_request_attempts_file(), $attempts);
    return false;
}

/** @param array<string, string> $values */
function persist_demo_request(array $values, string $networkCategory): string {
    ensure_portal_dirs();
    $requestId = 'DEMO-' . strtoupper(bin2hex(random_bytes(6)));
    $record = $values + ['request_id' => $requestId, 'submitted_at' => gmdate('c'),
        'network_hash' => hash('sha256', $networkCategory), 'status' => 'new'];
    $encoded = json_encode($record, JSON_UNESCAPED_SLASHES);
    if ($encoded === false || file_put_contents(demo_requests_file(), $encoded . "\n", FILE_APPEND | LOCK_EX) === false) {
        throw new RuntimeException('Unable to persist demo request.');
    }
    return $requestId;
}

/** @return array<int, array<string, mixed>> */
function organization_demo_requests(): array {
    $requests = [];
    $file = demo_requests_file();
    $lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
    foreach (is_array($lines) ? $lines : [] as $line) {
        $request = json_decode((string) $line, true);
        if (!is_array($request)) {
            continue;
        }
        $requestId = clean_text((string) ($request['request_id'] ?? ''));
        if ($requestId === '') {
            continue;
        }
        unset($request['network_hash']);
        $requests[$requestId] = $request;
    }

    $decisions = read_json_file(demo_request_decisions_file(), []);
    foreach ($requests as $requestId => &$request) {
        $decision = is_array($decisions[$requestId] ?? null) ? $decisions[$requestId] : [];
        $request['status'] = (string) ($decision['status'] ?? $request['status'] ?? 'new');
        $request['organization_id'] = (string) ($decision['organization_id'] ?? '');
        $request['reviewed_at'] = (string) ($decision['reviewed_at'] ?? '');
        $request['reviewed_by'] = (string) ($decision['reviewed_by'] ?? '');
    }
    unset($request);

    uasort($requests, static fn(array $a, array $b): int =>
        strcmp((string) ($b['submitted_at'] ?? ''), (string) ($a['submitted_at'] ?? '')));
    return array_values($requests);
}

function organization_demo_request(string $requestId): ?array {
    $requestId = strtoupper(clean_text($requestId));
    foreach (organization_demo_requests() as $request) {
        if (($request['request_id'] ?? '') === $requestId) {
            return $request;
        }
    }
    return null;
}

function suggested_organization_id(string $organizationName): string {
    $id = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', clean_text($organizationName)));
    $id = trim($id, '-');
    return substr($id !== '' ? $id : 'YUVA-ORG', 0, 40);
}

function organization_id_is_valid(string $organizationId): bool {
    return preg_match('/^[A-Z0-9][A-Z0-9-]{2,39}$/', $organizationId) === 1;
}

function record_demo_request_decision(array $admin, string $requestId, string $status, string $organizationId = ''): bool {
    $requestId = strtoupper(clean_text($requestId));
    $status = strtolower(clean_text($status));
    $organizationId = strtoupper(clean_text($organizationId));
    if (organization_demo_request($requestId) === null || !in_array($status, ['approved', 'rejected'], true)) {
        return false;
    }

    $decisions = read_json_file(demo_request_decisions_file(), []);
    $decisions[$requestId] = [
        'status' => $status,
        'organization_id' => $organizationId,
        'reviewed_at' => gmdate('c'),
        'reviewed_by' => normalize_email((string) ($admin['email'] ?? '')),
    ];
    write_json_file(demo_request_decisions_file(), $decisions);
    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'],
        'organization_demo_request.' . $status, 'organization_demo_request', $requestId, true,
        ['organization_id' => $organizationId]);
    return true;
}

function safety_reports_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'safety-reports.json';
}

function admin_credentials_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'admin-credentials.json';
}

function password_reset_tokens_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'password-reset-tokens.json';
}

function organization_admin_accounts_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-admin-accounts.json';
}

function organization_admin_invitation_tokens_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-admin-invitation-tokens.json';
}

function organization_admin_invitation_delivery_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-admin-invitation-delivery.jsonl';
}

function organization_student_memberships_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-student-memberships.json';
}

function organization_student_invitation_delivery_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'organization-student-invitation-delivery.jsonl';
}

function parent_accounts_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'parent-accounts.json';
}

function parent_student_links_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'parent-student-links.json';
}

function parent_activation_tokens_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'parent-activation-tokens.json';
}

function parent_activation_delivery_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'parent-activation-delivery.jsonl';
}

function security_audit_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'security-audit-log.jsonl';
}

function admin_credentials(): array {
    $stagingCredentials = staging_test_admin_credentials();
    if ($stagingCredentials !== null) {
        return array_merge([
            'role' => YUVA_ROLE_MASTER_ADMIN,
            'organization_id' => YUVA_PLATFORM_ORGANIZATION_ID,
        ], $stagingCredentials);
    }

    return array_merge([
        'email' => YUVA_ADMIN_EMAIL,
        'password_hash' => YUVA_ADMIN_PASSWORD_HASH,
        'role' => YUVA_ROLE_MASTER_ADMIN,
        'organization_id' => YUVA_PLATFORM_ORGANIZATION_ID,
    ], read_json_file(admin_credentials_file(), []));
}

function write_admin_credentials(array $credentials): void {
    write_json_file(admin_credentials_file(), [
        'email' => YUVA_PLATFORM_ADMIN_EMAIL,
        'password_hash' => (string) ($credentials['password_hash'] ?? YUVA_ADMIN_PASSWORD_HASH),
        'role' => YUVA_ROLE_MASTER_ADMIN,
        'organization_id' => YUVA_PLATFORM_ORGANIZATION_ID,
        'updated_at' => gmdate('c'),
    ]);
}

function password_hash_for_admin(string $password): string {
    return hash('sha256', YUVA_ADMIN_SALT . $password);
}

function staging_test_admin_credentials(): ?array {
    $fixture = staging_test_fixture_config();
    if ($fixture === null) {
        return null;
    }

    return [
        'email' => $fixture['admin_email'],
        'password_hash' => $fixture['admin_password_hash'],
    ];
}

function request_ip(): string {
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 64);
}

function request_user_agent(): string {
    return substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
}

function audit_log_event(
    ?string $actorUserId,
    string $role,
    ?string $organizationId,
    string $action,
    string $targetType,
    ?string $targetId,
    bool $success,
    array $metadata = []
): void {
    ensure_portal_dirs();
    $entry = [
        'timestamp' => gmdate('c'),
        'actor_user_id' => $actorUserId,
        'role' => $role,
        'organization_id' => $organizationId,
        'action' => $action,
        'target_type' => $targetType,
        'target_id' => $targetId,
        'success' => $success,
        'ip' => request_ip(),
        'user_agent' => request_user_agent(),
        'metadata' => $metadata,
    ];
    file_put_contents(security_audit_file(), json_encode($entry) . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function parent_accounts(): array {
    return read_json_file(parent_accounts_file(), []);
}

function write_parent_accounts(array $accounts): void {
    write_json_file(parent_accounts_file(), $accounts);
}

function parent_student_links(): array {
    return read_json_file(parent_student_links_file(), []);
}

function write_parent_student_links(array $links): void {
    write_json_file(parent_student_links_file(), $links);
}

function parent_activation_tokens(): array {
    return read_json_file(parent_activation_tokens_file(), []);
}

function write_parent_activation_tokens(array $tokens): void {
    write_json_file(parent_activation_tokens_file(), $tokens);
}

function normalize_email(string $email): string {
    return strtolower(trim($email));
}

function parent_actor_id(string $email): string {
    return 'parent:' . hash('sha256', normalize_email($email));
}

function admin_actor_id(string $email): string {
    return 'admin:' . hash('sha256', normalize_email($email));
}

function normalize_organization_id(string $value): string {
    $value = strtoupper(clean_text($value));
    $value = preg_replace('/[^A-Z0-9_-]/', '', $value) ?? '';
    return $value !== '' ? $value : YUVA_PLATFORM_ORGANIZATION_ID;
}

function student_organization_id(array $student): string {
    $code = clean_text((string) ($student['Organization Code'] ?? ''));
    return $code !== '' ? normalize_organization_id($code) : YUVA_PLATFORM_ORGANIZATION_ID;
}

function create_parent_account(string $parentEmail, string $password, string $studentId): void {
    $email = normalize_email($parentEmail);
    $studentId = normalize_yuva_id($studentId);
    if ($email === '' || $studentId === '' || password_policy_error($password) !== '') {
        return;
    }

    $accounts = parent_accounts();
    $existing = $accounts[$email] ?? [];
    if (($existing['password_hash'] ?? '') === '') {
        $accounts[$email] = [
            'email' => $email,
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'status' => 'active',
            'email_verified' => true,
            'role' => YUVA_ROLE_PARENT,
            'created_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ];
        write_parent_accounts($accounts);
    }

    link_parent_to_student($email, $studentId, student_organization_id(find_student($studentId) ?? []));
}

function ensure_parent_account_placeholder(string $parentEmail): void {
    $email = normalize_email($parentEmail);
    if ($email === '') {
        return;
    }

    $accounts = parent_accounts();
    if (!isset($accounts[$email]) || !is_array($accounts[$email])) {
        $accounts[$email] = [
            'email' => $email,
            'password_hash' => '',
            'status' => 'activation_pending',
            'email_verified' => false,
            'role' => YUVA_ROLE_PARENT,
            'created_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
        ];
        write_parent_accounts($accounts);
    }
}

function link_parent_to_student(string $parentEmail, string $studentId, string $organizationId = YUVA_PLATFORM_ORGANIZATION_ID): void {
    $email = normalize_email($parentEmail);
    $studentId = normalize_yuva_id($studentId);
    if ($email === '' || $studentId === '') {
        return;
    }

    $links = parent_student_links();
    $links[$email] ??= [];
    $links[$email][$studentId] = [
        'student_id' => $studentId,
        'organization_id' => $organizationId !== '' ? $organizationId : YUVA_PLATFORM_ORGANIZATION_ID,
        'status' => 'active',
        'linked_at' => gmdate('c'),
    ];
    write_parent_student_links($links);
}

function sync_parent_links_from_registrations(string $parentEmail): int {
    $email = normalize_email($parentEmail);
    if ($email === '') {
        return 0;
    }

    $linked = 0;
    foreach (registration_rows()['rows'] as $row) {
        if (normalize_email((string) ($row['Parent Email'] ?? '')) !== $email) {
            continue;
        }
        $studentId = normalize_yuva_id((string) ($row['Yuva Club ID'] ?? ''));
        if ($studentId === '') {
            continue;
        }
        $student = find_student($studentId);
        if ($student === null) {
            continue;
        }
        link_parent_to_student($email, $studentId, student_organization_id($student));
        $linked++;
    }
    return $linked;
}

function parent_has_existing_relationship(string $parentEmail): bool {
    $email = normalize_email($parentEmail);
    if ($email === '') {
        return false;
    }
    if (parent_linked_students($email) !== []) {
        return true;
    }
    return sync_parent_links_from_registrations($email) > 0;
}

function parent_account_by_email(string $email): ?array {
    $accounts = parent_accounts();
    $account = $accounts[normalize_email($email)] ?? null;
    return is_array($account) ? $account : null;
}

function parent_password_matches(string $email, string $password): bool {
    $account = parent_account_by_email($email);
    $hash = (string) ($account['password_hash'] ?? '');
    return $account !== null
        && ($account['status'] ?? '') === 'active'
        && !empty($account['email_verified'])
        && $hash !== ''
        && password_verify($password, $hash);
}

function create_parent_activation_token(string $parentEmail): ?string {
    $email = normalize_email($parentEmail);
    if ($email === '' || !parent_has_existing_relationship($email)) {
        return null;
    }

    ensure_parent_account_placeholder($email);

    $token = bin2hex(random_bytes(32));
    $tokenId = bin2hex(random_bytes(16));
    $tokens = parent_activation_tokens();
    $tokens[$tokenId] = [
        'token_hash' => hash('sha256', $token),
        'parent_email' => $email,
        'purpose' => 'parent_password_setup',
        'created_at' => gmdate('c'),
        'expires_at' => gmdate('c', time() + 3600),
        'used_at' => null,
    ];
    write_parent_activation_tokens($tokens);

    audit_log_event(parent_actor_id($email), YUVA_ROLE_PARENT, null, 'parent.activation.requested', 'parent', $email, true);
    return $tokenId . '.' . $token;
}

function parent_activation_record(string $activationToken): ?array {
    $parts = explode('.', $activationToken, 2);
    if (count($parts) !== 2) {
        return null;
    }

    [$tokenId, $token] = $parts;
    $tokens = parent_activation_tokens();
    $record = $tokens[$tokenId] ?? null;
    if (!is_array($record)) {
        return null;
    }
    if (($record['used_at'] ?? null) !== null) {
        return null;
    }
    if (strtotime((string) ($record['expires_at'] ?? '')) < time()) {
        return null;
    }
    if (!hash_equals((string) ($record['token_hash'] ?? ''), hash('sha256', $token))) {
        return null;
    }

    $record['token_id'] = $tokenId;
    return $record;
}

function complete_parent_activation(string $activationToken, string $password): bool {
    $record = parent_activation_record($activationToken);
    $email = normalize_email((string) ($record['parent_email'] ?? ''));
    if ($record === null || $email === '' || password_policy_error($password) !== '' || !parent_has_existing_relationship($email)) {
        audit_log_event($email !== '' ? parent_actor_id($email) : null, YUVA_ROLE_PARENT, null, 'parent.activation.completed', 'parent', $email !== '' ? $email : null, false);
        return false;
    }

    $accounts = parent_accounts();
    $existing = is_array($accounts[$email] ?? null) ? $accounts[$email] : [];
    $accounts[$email] = array_merge($existing, [
        'email' => $email,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'status' => 'active',
        'email_verified' => true,
        'role' => YUVA_ROLE_PARENT,
        'activated_at' => gmdate('c'),
        'updated_at' => gmdate('c'),
    ]);
    if (empty($accounts[$email]['created_at'])) {
        $accounts[$email]['created_at'] = gmdate('c');
    }
    write_parent_accounts($accounts);

    $tokens = parent_activation_tokens();
    $tokenId = (string) ($record['token_id'] ?? '');
    if ($tokenId !== '' && isset($tokens[$tokenId])) {
        $tokens[$tokenId]['used_at'] = gmdate('c');
        write_parent_activation_tokens($tokens);
    }

    audit_log_event(parent_actor_id($email), YUVA_ROLE_PARENT, null, 'parent.activation.completed', 'parent', $email, true);
    return true;
}

function public_base_url(): string {
    $host = clean_text((string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($host === '') {
        return 'https://www.yuvaclub.app';
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    return ($isHttps ? 'https://' : 'http://') . $host;
}

function parent_activation_url(string $activationToken): string {
    return public_base_url() . '/parent-activate.php?token=' . rawurlencode($activationToken);
}

function yuva_email_from_address(): string {
    $from = trim((string) (getenv('YUVA_EMAIL_FROM') ?: 'DoNotReply@yuvaclub.app'));
    return filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : 'DoNotReply@yuvaclub.app';
}

function yuva_email_reply_to_address(): string {
    $replyTo = trim((string) (getenv('YUVA_EMAIL_REPLY_TO') ?: 'support@yuvaclub.app'));
    return filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : 'support@yuvaclub.app';
}

function yuva_email_connection_parts(string $connectionString): array {
    $parts = [];
    foreach (explode(';', $connectionString) as $part) {
        if (strpos($part, '=') === false) {
            continue;
        }
        [$key, $value] = explode('=', $part, 2);
        $parts[strtolower(trim($key))] = trim($value);
    }
    return $parts;
}

function send_yuva_email_via_azure(string $to, string $subject, string $plainText, string $html = ''): bool {
    $connectionString = trim((string) (getenv('YUVA_EMAIL_CONNECTION_STRING') ?: ''));
    if ($connectionString === '' || !function_exists('curl_init')) {
        return false;
    }

    $parts = yuva_email_connection_parts($connectionString);
    $endpoint = rtrim((string) ($parts['endpoint'] ?? ''), '/');
    $accessKey = (string) ($parts['accesskey'] ?? '');
    if ($endpoint === '' || $accessKey === '') {
        error_log('Yuva Club Azure email is not configured correctly.');
        return false;
    }

    $url = $endpoint . '/emails:send?api-version=2023-03-31';
    $payload = [
        'senderAddress' => yuva_email_from_address(),
        'recipients' => [
            'to' => [
                ['address' => $to],
            ],
        ],
        'content' => [
            'subject' => $subject,
            'plainText' => $plainText,
        ],
    ];
    if ($html !== '') {
        $payload['content']['html'] = $html;
    }

    $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
    if ($body === false) {
        return false;
    }

    $urlParts = parse_url($url);
    $host = (string) ($urlParts['host'] ?? '');
    $path = (string) ($urlParts['path'] ?? '');
    $query = isset($urlParts['query']) ? '?' . $urlParts['query'] : '';
    $pathAndQuery = $path . $query;
    $date = gmdate('D, d M Y H:i:s') . ' GMT';
    $contentHash = base64_encode(hash('sha256', $body, true));
    $decodedKey = base64_decode($accessKey, true);
    if ($host === '' || $pathAndQuery === '' || $decodedKey === false) {
        return false;
    }
    $stringToSign = "POST\n{$pathAndQuery}\n{$date};{$host};{$contentHash}";
    $signature = base64_encode(hash_hmac('sha256', $stringToSign, $decodedKey, true));
    $authorization = 'HMAC-SHA256 SignedHeaders=x-ms-date;host;x-ms-content-sha256&Signature=' . $signature;

    $curl = curl_init($url);
    if ($curl === false) {
        return false;
    }
    curl_setopt_array($curl, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-ms-date: ' . $date,
            'x-ms-content-sha256: ' . $contentHash,
            'Authorization: ' . $authorization,
        ],
    ]);
    curl_exec($curl);
    $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $error = curl_error($curl);
    curl_close($curl);

    if ($status >= 200 && $status < 300) {
        return true;
    }
    error_log('Yuva Club Azure email send failed. HTTP status: ' . $status . ($error !== '' ? ' Error: ' . $error : ''));
    return false;
}

function send_yuva_email(string $to, string $subject, string $plainText, string $replyTo = '', string $html = ''): bool {
    $to = normalize_email($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $provider = strtolower(trim((string) (getenv('YUVA_EMAIL_PROVIDER') ?: '')));
    if ($provider === 'azure_communication_services' || $provider === 'azure') {
        return send_yuva_email_via_azure($to, $subject, $plainText, $html);
    }

    $from = yuva_email_from_address();
    $replyToAddress = filter_var($replyTo, FILTER_VALIDATE_EMAIL) ? $replyTo : yuva_email_reply_to_address();
    $headers = "From: {$from}\r\n"
        . "Reply-To: {$replyToAddress}\r\n";
    return @mail($to, $subject, $plainText, $headers);
}

function password_reset_tokens(): array {
    return read_json_file(password_reset_tokens_file(), []);
}

function write_password_reset_tokens(array $tokens): void {
    write_json_file(password_reset_tokens_file(), $tokens);
}

function password_reset_url(string $token): string {
    return public_base_url() . '/reset-password.php?token=' . rawurlencode($token);
}

function password_reset_login_url(string $accountType): string {
    return match ($accountType) {
        'parent' => 'parent-login.php',
        'admin', 'master_admin', 'organization_admin' => 'admin-login.php',
        default => 'portal-login.php',
    };
}

function password_reset_account_for_email(string $email, string $accountType): ?array {
    $email = normalize_email($email);
    $accountType = clean_text($accountType);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }

    if ($accountType === 'student') {
        foreach (student_accounts() as $studentId => $account) {
            if (normalize_email((string) ($account['student_email'] ?? '')) === $email && ($account['status'] ?? '') === 'active') {
                return [
                    'type' => 'student',
                    'key' => normalize_yuva_id((string) ($account['yuva_id'] ?? $studentId)),
                    'email' => $email,
                    'label' => 'student account',
                    'role' => YUVA_ROLE_STUDENT,
                ];
            }
        }
        return null;
    }

    if ($accountType === 'parent') {
        $account = parent_account_by_email($email);
        if ($account !== null && ($account['status'] ?? '') === 'active') {
            return [
                'type' => 'parent',
                'key' => $email,
                'email' => $email,
                'label' => 'parent account',
                'role' => YUVA_ROLE_PARENT,
            ];
        }
        return null;
    }

    if ($accountType === 'admin') {
        if ($email === YUVA_PLATFORM_ADMIN_EMAIL) {
            return [
                'type' => 'master_admin',
                'key' => YUVA_PLATFORM_ADMIN_EMAIL,
                'email' => $email,
                'label' => 'platform administrator account',
                'role' => YUVA_ROLE_MASTER_ADMIN,
            ];
        }
        $account = organization_admin_by_email($email);
        if (
            $account !== null
            && ($account['role'] ?? '') === YUVA_ROLE_ORGANIZATION_ADMIN
            && ($account['status'] ?? '') === 'active'
            && !empty($account['email_verified'])
        ) {
            return [
                'type' => 'organization_admin',
                'key' => $email,
                'email' => $email,
                'label' => 'organization administrator account',
                'role' => YUVA_ROLE_ORGANIZATION_ADMIN,
                'organization_id' => normalize_organization_id((string) ($account['organization_id'] ?? '')),
            ];
        }
    }

    return null;
}

function send_password_reset_email(string $email, string $url, string $accountLabel): bool {
    $subject = 'Reset your YUVA Club password';
    $message = "Hello,\n\n"
        . "Use this secure link to reset your YUVA Club {$accountLabel} password:\n\n"
        . $url . "\n\n"
        . "This link is single-use and expires in 60 minutes. If you did not request this reset, you can ignore this email.\n\n"
        . "YUVA Club";

    return send_yuva_email($email, $subject, $message);
}

function request_password_reset(string $email, string $accountType): bool {
    $email = normalize_email($email);
    $account = password_reset_account_for_email($email, $accountType);
    if ($account === null) {
        audit_log_event(null, YUVA_ROLE_STUDENT, null, 'password_reset.request', 'account', hash('sha256', $email), false, ['reason' => 'not_found_or_inactive', 'account_type' => clean_text($accountType)]);
        return false;
    }

    $token = bin2hex(random_bytes(32));
    $tokenId = bin2hex(random_bytes(16));
    $tokens = password_reset_tokens();
    $tokens[$tokenId] = [
        'token_hash' => hash('sha256', $token),
        'account_type' => $account['type'],
        'account_key' => $account['key'],
        'email' => $account['email'],
        'role' => $account['role'],
        'organization_id' => $account['organization_id'] ?? null,
        'created_at' => gmdate('c'),
        'expires_at' => gmdate('c', time() + 3600),
        'used_at' => null,
    ];
    write_password_reset_tokens($tokens);

    $sent = send_password_reset_email($account['email'], password_reset_url($tokenId . '.' . $token), $account['label']);
    audit_log_event(
        $account['type'] === 'parent' ? parent_actor_id($account['email']) : ($account['type'] === 'student' ? $account['key'] : admin_actor_id($account['email'])),
        $account['role'],
        $account['organization_id'] ?? null,
        'password_reset.request',
        'account',
        $account['type'] === 'student' ? $account['key'] : $account['email'],
        $sent,
        ['account_type' => $account['type'], 'email_delivery' => $sent ? 'sent' : 'failed']
    );
    return $sent;
}

function password_reset_token_record(string $token): ?array {
    $parts = explode('.', trim($token), 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$tokenId, $secret] = $parts;
    if (!preg_match('/\A[a-f0-9]{32}\z/', $tokenId) || !preg_match('/\A[a-f0-9]{64}\z/', $secret)) {
        return null;
    }
    $tokens = password_reset_tokens();
    $record = $tokens[$tokenId] ?? null;
    if (!is_array($record) || !empty($record['used_at'])) {
        return null;
    }
    if (strtotime((string) ($record['expires_at'] ?? '')) < time()) {
        return null;
    }
    if (!hash_equals((string) ($record['token_hash'] ?? ''), hash('sha256', $secret))) {
        return null;
    }
    $record['token_id'] = $tokenId;
    return $record;
}

function complete_password_reset(string $token, string $password): bool {
    $record = password_reset_token_record($token);
    if ($record === null) {
        return false;
    }

    $accountType = (string) ($record['account_type'] ?? '');
    $passwordError = $accountType === 'student'
        ? student_password_policy_error($password)
        : password_policy_error($password);
    if ($passwordError !== '') {
        return false;
    }
    $accountIdentifier = (string) ($record['account_key'] ?? '');
    $email = normalize_email((string) ($record['email'] ?? ''));
    $ok = false;

    if ($accountType === 'student') {
        $studentId = normalize_yuva_id($accountIdentifier);
        $accounts = student_accounts();
        if (is_array($accounts[$studentId] ?? null)) {
            $accounts[$studentId]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $accounts[$studentId]['updated_at'] = gmdate('c');
            write_student_accounts($accounts);
            $ok = true;
        }
    } elseif ($accountType === 'parent') {
        $accounts = parent_accounts();
        if ($email !== '' && is_array($accounts[$email] ?? null) && ($accounts[$email]['status'] ?? '') === 'active') {
            $accounts[$email]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $accounts[$email]['updated_at'] = gmdate('c');
            write_parent_accounts($accounts);
            $ok = true;
        }
    } elseif ($accountType === 'master_admin' && $email === YUVA_PLATFORM_ADMIN_EMAIL) {
        write_admin_credentials([
            'password_hash' => password_hash_for_admin($password),
        ]);
        $ok = true;
    } elseif ($accountType === 'organization_admin') {
        $accounts = organization_admin_accounts();
        if ($email !== '' && is_array($accounts[$email] ?? null) && ($accounts[$email]['status'] ?? '') === 'active') {
            $accounts[$email]['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $accounts[$email]['email_verified'] = true;
            $accounts[$email]['updated_at'] = gmdate('c');
            write_organization_admin_accounts($accounts);
            $ok = true;
        }
    }

    if (!$ok) {
        audit_log_event(null, (string) ($record['role'] ?? YUVA_ROLE_STUDENT), $record['organization_id'] ?? null, 'password_reset.complete', 'account', $email !== '' ? $email : $accountIdentifier, false, ['account_type' => $accountType]);
        return false;
    }

    $tokens = password_reset_tokens();
    $tokenId = (string) ($record['token_id'] ?? '');
    if ($tokenId !== '' && isset($tokens[$tokenId])) {
        $tokens[$tokenId]['used_at'] = gmdate('c');
        write_password_reset_tokens($tokens);
    }

    audit_log_event(
        $accountType === 'parent' ? parent_actor_id($email) : ($accountType === 'student' ? normalize_yuva_id($accountIdentifier) : admin_actor_id($email)),
        (string) ($record['role'] ?? YUVA_ROLE_STUDENT),
        $record['organization_id'] ?? null,
        'password_reset.complete',
        'account',
        $accountType === 'student' ? normalize_yuva_id($accountIdentifier) : $email,
        true,
        ['account_type' => $accountType]
    );
    return true;
}

function send_parent_activation_email(string $parentEmail, string $activationUrl): bool {
    $email = normalize_email($parentEmail);
    if ($email === '') {
        return false;
    }

    $subject = 'Set up your YUVA Club parent account';
    $message = "Hello,\n\n"
        . "Use this secure link to set up your YUVA Club parent account password:\n\n"
        . $activationUrl . "\n\n"
        . "This link expires in 60 minutes. If you did not request this, you can ignore this email.\n\n"
        . "YUVA Club";

    $sent = send_yuva_email($email, $subject, $message);
    if ((getenv('YUVA_CAPTURE_PARENT_ACTIVATION_LINKS') ?: '') === '1') {
        file_put_contents(parent_activation_delivery_file(), json_encode([
            'created_at' => gmdate('c'),
            'parent_email_hash' => hash('sha256', $email),
            'delivery' => $sent ? 'mail_and_development_file' : 'development_file',
            'activation_url' => $activationUrl,
        ]) . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    return $sent;
}

function organization_admin_accounts(): array {
    return read_json_file(organization_admin_accounts_file(), []);
}

function write_organization_admin_accounts(array $accounts): void {
    write_json_file(organization_admin_accounts_file(), $accounts);
}

function organization_admin_invitation_tokens(): array {
    return read_json_file(organization_admin_invitation_tokens_file(), []);
}

function write_organization_admin_invitation_tokens(array $tokens): void {
    write_json_file(organization_admin_invitation_tokens_file(), $tokens);
}

function organization_admin_by_email(string $email): ?array {
    $account = organization_admin_accounts()[normalize_email($email)] ?? null;
    return is_array($account) ? $account : null;
}

function organization_admin_public_view(array $account): array {
    unset($account['password_hash']);
    return $account;
}

function organization_options(): array {
    $options = [];
    foreach (portal_students() as $student) {
        $orgId = student_organization_id($student);
        if ($orgId !== YUVA_PLATFORM_ORGANIZATION_ID) {
            $options[$orgId] = $orgId;
        }
    }
    foreach (organization_admin_accounts() as $account) {
        $orgId = normalize_organization_id((string) ($account['organization_id'] ?? ''));
        if ($orgId !== YUVA_PLATFORM_ORGANIZATION_ID) {
            $options[$orgId] = $orgId;
        }
    }
    ksort($options);
    return $options;
}

function organization_admin_invitation_url(string $token): string {
    return public_base_url() . '/organization-admin-activate.php?token=' . rawurlencode($token);
}

function send_organization_admin_invitation_email(string $email, string $fullName, string $invitationUrl, string $purpose = 'invitation'): bool {
    $email = normalize_email($email);
    if ($email === '') {
        return false;
    }

    $subject = $purpose === 'password_reset' ? 'Reset your YUVA Club organization admin password' : 'Activate your YUVA Club organization admin account';
    $greeting = $fullName !== '' ? "Hello {$fullName}," : 'Hello,';
    $message = $greeting . "\n\n"
        . "Use this secure link to set up your YUVA Club organization administrator password:\n\n"
        . $invitationUrl . "\n\n"
        . "This link is single-use and expires in 72 hours. If you did not expect this invitation, please contact YUVA Club support.\n\n"
        . "YUVA Club";

    $sent = send_yuva_email($email, $subject, $message);
    if ((getenv('YUVA_CAPTURE_ADMIN_INVITATION_LINKS') ?: '') === '1') {
        file_put_contents(organization_admin_invitation_delivery_file(), json_encode([
            'created_at' => gmdate('c'),
            'admin_email_hash' => hash('sha256', $email),
            'delivery' => $sent ? 'mail_and_development_file' : 'development_file',
            'purpose' => $purpose,
            'activation_url' => $invitationUrl,
        ]) . PHP_EOL, FILE_APPEND | LOCK_EX);
        return true;
    }

    return $sent;
}

function create_organization_admin_token(string $email, string $purpose = 'invitation'): ?string {
    $email = normalize_email($email);
    $account = organization_admin_by_email($email);
    if ($email === '' || $account === null || ($account['role'] ?? '') !== YUVA_ROLE_ORGANIZATION_ADMIN) {
        return null;
    }

    $token = bin2hex(random_bytes(32));
    $tokenId = bin2hex(random_bytes(16));
    $tokens = organization_admin_invitation_tokens();
    $tokens[$tokenId] = [
        'token_hash' => hash('sha256', $token),
        'admin_email' => $email,
        'purpose' => $purpose,
        'created_at' => gmdate('c'),
        'expires_at' => gmdate('c', time() + 259200),
        'used_at' => null,
    ];
    write_organization_admin_invitation_tokens($tokens);
    return $tokenId . '.' . $token;
}

function organization_admin_token_record(string $token): ?array {
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) {
        return null;
    }
    [$tokenId, $secret] = $parts;
    $tokens = organization_admin_invitation_tokens();
    $record = $tokens[$tokenId] ?? null;
    if (!is_array($record) || !empty($record['used_at'])) {
        return null;
    }
    if (strtotime((string) ($record['expires_at'] ?? '')) < time()) {
        return null;
    }
    if (!hash_equals((string) ($record['token_hash'] ?? ''), hash('sha256', $secret))) {
        return null;
    }
    $record['token_id'] = $tokenId;
    return $record;
}

function provision_organization_admin_invitation(array $admin, string $organizationId, string $fullName, string $email, string $role, string $status): bool {
    $email = normalize_email($email);
    $organizationId = normalize_organization_id($organizationId);
    $fullName = clean_text($fullName);
    $status = in_array($status, ['pending_invitation', 'suspended'], true) ? $status : 'pending_invitation';
    if ($email === '' || $organizationId === YUVA_PLATFORM_ORGANIZATION_ID || $fullName === '' || $role !== YUVA_ROLE_ORGANIZATION_ADMIN) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.invitation.create', 'organization_admin', $email, false, ['reason' => 'invalid_input']);
        return false;
    }
    if ($email === YUVA_PLATFORM_ADMIN_EMAIL) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.invitation.create', 'organization_admin', $email, false, ['reason' => 'master_admin_reserved']);
        return false;
    }

    $accounts = organization_admin_accounts();
    $existing = is_array($accounts[$email] ?? null) ? $accounts[$email] : [];
    $accounts[$email] = array_merge($existing, [
        'email' => $email,
        'full_name' => $fullName,
        'role' => YUVA_ROLE_ORGANIZATION_ADMIN,
        'organization_id' => $organizationId,
        'status' => $status,
        'email_verified' => false,
        'invitation_status' => $status === 'suspended' ? 'not_sent_suspended' : 'pending',
        'invited_at' => $existing['invited_at'] ?? gmdate('c'),
        'updated_at' => gmdate('c'),
        'last_login_at' => $existing['last_login_at'] ?? '',
    ]);
    if (!array_key_exists('password_hash', $accounts[$email])) {
        $accounts[$email]['password_hash'] = '';
    }
    write_organization_admin_accounts($accounts);

    if ($status === 'suspended') {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.invitation.create', 'organization_admin', $email, true, ['organization_id' => $organizationId, 'status' => $status]);
        return true;
    }

    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.invitation.create', 'organization_admin', $email, true, ['organization_id' => $organizationId, 'status' => $status]);
    return send_organization_admin_invitation($admin, $email, 'invitation');
}

function send_organization_admin_invitation(array $admin, string $email, string $purpose = 'invitation'): bool {
    $email = normalize_email($email);
    $accounts = organization_admin_accounts();
    $account = is_array($accounts[$email] ?? null) ? $accounts[$email] : null;
    if ($account === null || ($account['role'] ?? '') !== YUVA_ROLE_ORGANIZATION_ADMIN || ($account['status'] ?? '') === 'suspended') {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.invitation.send', 'organization_admin', $email, false, ['reason' => 'not_invitable']);
        return false;
    }

    $token = create_organization_admin_token($email, $purpose);
    if ($token === null) {
        return false;
    }
    $url = organization_admin_invitation_url($token);
    $sent = send_organization_admin_invitation_email($email, (string) ($account['full_name'] ?? ''), $url, $purpose);

    $accounts[$email]['invitation_status'] = $sent ? 'sent' : 'delivery_failed';
    $accounts[$email]['invitation_sent_at'] = gmdate('c');
    $accounts[$email]['updated_at'] = gmdate('c');
    write_organization_admin_accounts($accounts);

    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], $purpose === 'password_reset' ? 'organization_admin.password_reset.send' : 'organization_admin.invitation.send', 'organization_admin', $email, true, [
        'organization_id' => $account['organization_id'] ?? null,
        'email_delivery' => $sent ? 'sent' : 'failed',
    ]);
    return true;
}

function complete_organization_admin_invitation(string $token, string $password): bool {
    $record = organization_admin_token_record($token);
    $email = normalize_email((string) ($record['admin_email'] ?? ''));
    if ($record === null || $email === '' || password_policy_error($password) !== '') {
        audit_log_event($email !== '' ? admin_actor_id($email) : null, YUVA_ROLE_ORGANIZATION_ADMIN, null, 'organization_admin.invitation.complete', 'organization_admin', $email !== '' ? $email : null, false);
        return false;
    }

    $accounts = organization_admin_accounts();
    $account = is_array($accounts[$email] ?? null) ? $accounts[$email] : null;
    if ($account === null || ($account['role'] ?? '') !== YUVA_ROLE_ORGANIZATION_ADMIN || ($account['status'] ?? '') === 'suspended') {
        audit_log_event(admin_actor_id($email), YUVA_ROLE_ORGANIZATION_ADMIN, null, 'organization_admin.invitation.complete', 'organization_admin', $email, false, ['reason' => 'invalid_account']);
        return false;
    }

    $accounts[$email] = array_merge($account, [
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        'status' => 'active',
        'email_verified' => true,
        'invitation_status' => 'accepted',
        'activated_at' => gmdate('c'),
        'updated_at' => gmdate('c'),
    ]);
    write_organization_admin_accounts($accounts);

    $tokens = organization_admin_invitation_tokens();
    $tokenId = (string) ($record['token_id'] ?? '');
    if ($tokenId !== '' && isset($tokens[$tokenId])) {
        $tokens[$tokenId]['used_at'] = gmdate('c');
        write_organization_admin_invitation_tokens($tokens);
    }

    audit_log_event(admin_actor_id($email), YUVA_ROLE_ORGANIZATION_ADMIN, (string) ($account['organization_id'] ?? ''), 'organization_admin.invitation.complete', 'organization_admin', $email, true);
    return true;
}

function update_organization_admin_status(array $admin, string $email, string $status): bool {
    $email = normalize_email($email);
    $status = in_array($status, ['active', 'suspended'], true) ? $status : '';
    $accounts = organization_admin_accounts();
    if ($email === '' || $status === '' || !is_array($accounts[$email] ?? null)) {
        return false;
    }
    $accounts[$email]['status'] = $status;
    $accounts[$email]['updated_at'] = gmdate('c');
    write_organization_admin_accounts($accounts);
    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.status.update', 'organization_admin', $email, true, ['status' => $status]);
    return true;
}

function update_organization_admin_assignment(array $admin, string $email, string $organizationId): bool {
    $email = normalize_email($email);
    $organizationId = normalize_organization_id($organizationId);
    $accounts = organization_admin_accounts();
    if ($email === '' || $organizationId === YUVA_PLATFORM_ORGANIZATION_ID || !is_array($accounts[$email] ?? null)) {
        return false;
    }
    $accounts[$email]['organization_id'] = $organizationId;
    $accounts[$email]['updated_at'] = gmdate('c');
    write_organization_admin_accounts($accounts);
    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.assignment.update', 'organization_admin', $email, true, ['organization_id' => $organizationId]);
    return true;
}

function delete_organization_admin_account(array $admin, string $email): bool {
    $email = normalize_email($email);
    $accounts = organization_admin_accounts();
    if ($email === '' || $email === YUVA_PLATFORM_ADMIN_EMAIL || !is_array($accounts[$email] ?? null)) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.account.delete', 'organization_admin', $email, false, ['reason' => 'invalid_or_reserved']);
        return false;
    }

    unset($accounts[$email]);
    write_organization_admin_accounts($accounts);

    $tokens = organization_admin_invitation_tokens();
    foreach ($tokens as $tokenId => $token) {
        if (is_array($token) && normalize_email((string) ($token['admin_email'] ?? '')) === $email) {
            unset($tokens[$tokenId]);
        }
    }
    write_organization_admin_invitation_tokens($tokens);

    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_admin.account.delete', 'organization_admin', $email, true);
    return true;
}

function organization_admin_password_matches(string $email, string $password): ?array {
    $email = normalize_email($email);
    $account = organization_admin_by_email($email);
    $hash = (string) ($account['password_hash'] ?? '');
    if (
        $account === null
        || ($account['role'] ?? '') !== YUVA_ROLE_ORGANIZATION_ADMIN
        || ($account['status'] ?? '') !== 'active'
        || empty($account['email_verified'])
        || $hash === ''
        || !password_verify($password, $hash)
    ) {
        return null;
    }
    return $account;
}

function record_organization_admin_login(string $email): void {
    $email = normalize_email($email);
    $accounts = organization_admin_accounts();
    if (!is_array($accounts[$email] ?? null)) {
        return;
    }
    $accounts[$email]['last_login_at'] = gmdate('c');
    $accounts[$email]['updated_at'] = gmdate('c');
    write_organization_admin_accounts($accounts);
}

function organization_membership_statuses(): array {
    return ['Invited', 'Active', 'Inactive', 'Transferred', 'Archived'];
}

function normalize_membership_status(string $status): string {
    $status = clean_text($status);
    foreach (organization_membership_statuses() as $allowed) {
        if (strcasecmp($status, $allowed) === 0) {
            return $allowed;
        }
    }
    return 'Invited';
}

function organization_student_memberships(): array {
    return read_json_file(organization_student_memberships_file(), []);
}

function write_organization_student_memberships(array $memberships): void {
    write_json_file(organization_student_memberships_file(), $memberships);
}

function organization_student_membership_key(string $organizationId, string $studentId = '', string $studentEmail = ''): string {
    $organizationId = normalize_organization_id($organizationId);
    $studentId = normalize_yuva_id($studentId);
    $studentEmail = normalize_email($studentEmail);
    $target = $studentId !== '' ? $studentId : ('EMAIL-' . hash('sha256', $studentEmail));
    return $organizationId . ':' . $target;
}

function organization_student_membership_defaults(string $organizationId, string $studentId = '', string $studentEmail = ''): array {
    return [
        'organization_id' => normalize_organization_id($organizationId),
        'student_id' => normalize_yuva_id($studentId),
        'student_email' => normalize_email($studentEmail),
        'status' => 'Invited',
        'group' => '',
        'coach' => '',
        'teacher' => '',
        'moderator' => '',
        'source' => 'organization',
        'created_at' => gmdate('c'),
        'updated_at' => gmdate('c'),
        'invited_at' => '',
        'activated_at' => '',
        'archived_at' => '',
        'transferred_to_organization_id' => '',
        'notes' => '',
    ];
}

function activate_organization_student_membership_from_registration(string $organizationId, string $studentId, string $studentEmail): bool {
    $organizationId = normalize_organization_id($organizationId);
    $studentId = normalize_yuva_id($studentId);
    $studentEmail = normalize_email($studentEmail);
    if ($organizationId === YUVA_PLATFORM_ORGANIZATION_ID || $studentId === '' || $studentEmail === '') {
        return false;
    }

    $memberships = organization_student_memberships();
    $studentKey = organization_student_membership_key($organizationId, $studentId, $studentEmail);
    $emailKey = organization_student_membership_key($organizationId, '', $studentEmail);
    $emailInvite = is_array($memberships[$emailKey] ?? null) ? $memberships[$emailKey] : [];
    $studentMembership = is_array($memberships[$studentKey] ?? null) ? $memberships[$studentKey] : [];
    $base = $emailInvite !== [] ? $emailInvite : organization_student_membership_defaults($organizationId, $studentId, $studentEmail);

    $memberships[$studentKey] = array_merge($base, $studentMembership, [
        'organization_id' => $organizationId,
        'student_id' => $studentId,
        'student_email' => $studentEmail,
        'status' => 'Active',
        'source' => ($emailInvite !== [] ? 'organization_invitation' : 'registration'),
        'activated_at' => (string) (($studentMembership['activated_at'] ?? '') ?: gmdate('c')),
        'updated_at' => gmdate('c'),
    ]);

    if ($emailKey !== $studentKey && isset($memberships[$emailKey])) {
        unset($memberships[$emailKey]);
    }

    write_organization_student_memberships($memberships);
    audit_log_event(null, YUVA_ROLE_STUDENT, $organizationId, 'organization_student.invitation.accepted', 'student_membership', $studentKey, true, [
        'student_id' => $studentId,
        'student_email_hash' => hash('sha256', $studentEmail),
        'matched_invitation' => $emailInvite !== [],
    ]);
    return true;
}

function organization_student_memberships_for_org(string $organizationId): array {
    $organizationId = normalize_organization_id($organizationId);
    if ($organizationId === YUVA_PLATFORM_ORGANIZATION_ID) {
        return [];
    }

    $memberships = [];
    foreach (organization_student_memberships() as $key => $membership) {
        if (!is_array($membership) || normalize_organization_id((string) ($membership['organization_id'] ?? '')) !== $organizationId) {
            continue;
        }
        $studentId = normalize_yuva_id((string) ($membership['student_id'] ?? ''));
        $studentEmail = normalize_email((string) ($membership['student_email'] ?? ''));
        if ($studentId === '' && $studentEmail !== '') {
            foreach (portal_students() as $registeredStudentId => $student) {
                if (
                    student_organization_id($student) === $organizationId
                    && normalize_email((string) ($student['Student Email'] ?? '')) === $studentEmail
                    && normalize_yuva_id((string) $registeredStudentId) !== ''
                ) {
                    continue 2;
                }
            }
        }
        $memberships[$key] = array_merge(organization_student_membership_defaults($organizationId), $membership);
    }

    foreach (portal_students() as $studentId => $student) {
        if (student_organization_id($student) !== $organizationId) {
            continue;
        }
        $key = organization_student_membership_key($organizationId, (string) $studentId);
        if (!isset($memberships[$key])) {
            $memberships[$key] = array_merge(organization_student_membership_defaults($organizationId, (string) $studentId, (string) ($student['Student Email'] ?? '')), [
                'status' => 'Active',
                'source' => 'registration',
                'activated_at' => (string) ($student['Submitted At'] ?? ''),
            ]);
        }
    }

    uasort($memberships, static function (array $a, array $b): int {
        return strcmp((string) ($a['student_id'] ?: $a['student_email']), (string) ($b['student_id'] ?: $b['student_email']));
    });
    return $memberships;
}

function organization_student_membership(string $organizationId, string $membershipKey): ?array {
    $organizationId = normalize_organization_id($organizationId);
    $memberships = organization_student_memberships_for_org($organizationId);
    $membership = $memberships[$membershipKey] ?? null;
    return is_array($membership) ? $membership : null;
}

function organization_student_can_access(string $organizationId, string $studentId): bool {
    $organizationId = normalize_organization_id($organizationId);
    $studentId = normalize_yuva_id($studentId);
    if ($organizationId === YUVA_PLATFORM_ORGANIZATION_ID || $studentId === '') {
        return false;
    }
    foreach (organization_student_memberships_for_org($organizationId) as $membership) {
        if (($membership['student_id'] ?? '') === $studentId && ($membership['status'] ?? '') !== 'Archived') {
            return true;
        }
    }
    return false;
}

function send_organization_student_invitation_email(string $studentEmail, string $organizationId): bool {
    $studentEmail = normalize_email($studentEmail);
    $organizationId = normalize_organization_id($organizationId);
    if ($studentEmail === '' || $organizationId === YUVA_PLATFORM_ORGANIZATION_ID) {
        return false;
    }

    $subject = 'You are invited to join YUVA Club';
    $message = "Hello,\n\n"
        . "You have been invited to join YUVA Club through organization {$organizationId}.\n\n"
        . "Visit " . public_base_url() . "/registration.php to create or connect your student account. Keep this organization code: {$organizationId}.\n\n"
        . "YUVA Club";

    $sent = send_yuva_email($studentEmail, $subject, $message);
    if ((getenv('YUVA_CAPTURE_STUDENT_INVITATION_LINKS') ?: '') === '1') {
        file_put_contents(organization_student_invitation_delivery_file(), json_encode([
            'created_at' => gmdate('c'),
            'student_email_hash' => hash('sha256', $studentEmail),
            'organization_id' => $organizationId,
            'delivery' => $sent ? 'mail_and_development_file' : 'development_file',
            'registration_url' => public_base_url() . '/registration.php',
        ]) . PHP_EOL, FILE_APPEND | LOCK_EX);
        return true;
    }
    return $sent;
}

function upsert_organization_student_membership(array $admin, array $input): array {
    $organizationId = normalize_organization_id((string) ($admin['organization_id'] ?? ''));
    $studentId = normalize_yuva_id((string) ($input['student_id'] ?? ''));
    $studentEmail = normalize_email((string) ($input['student_email'] ?? ''));
    $status = normalize_membership_status((string) ($input['status'] ?? 'Invited'));
    if ($organizationId === YUVA_PLATFORM_ORGANIZATION_ID || ($studentId === '' && $studentEmail === '')) {
        return ['ok' => false, 'error' => 'Invalid organization membership request.'];
    }
    if ($studentId !== '' && find_student($studentId) === null) {
        return ['ok' => false, 'error' => 'YUVA ID was not found. Invite the student by email first.'];
    }
    if ($studentId !== '') {
        $student = find_student($studentId);
        $studentEmail = $studentEmail !== '' ? $studentEmail : normalize_email((string) ($student['Student Email'] ?? ''));
    }

    $memberships = organization_student_memberships();
    $key = organization_student_membership_key($organizationId, $studentId, $studentEmail);
    $existing = is_array($memberships[$key] ?? null) ? $memberships[$key] : organization_student_membership_defaults($organizationId, $studentId, $studentEmail);
    $memberships[$key] = array_merge($existing, [
        'organization_id' => $organizationId,
        'student_id' => $studentId,
        'student_email' => $studentEmail,
        'status' => $status,
        'group' => clean_text((string) ($input['group'] ?? ($existing['group'] ?? ''))),
        'coach' => clean_text((string) ($input['coach'] ?? ($existing['coach'] ?? ''))),
        'teacher' => clean_text((string) ($input['teacher'] ?? ($existing['teacher'] ?? ''))),
        'moderator' => clean_text((string) ($input['moderator'] ?? ($existing['moderator'] ?? ''))),
        'notes' => clean_text((string) ($input['notes'] ?? ($existing['notes'] ?? ''))),
        'source' => clean_text((string) ($input['source'] ?? ($existing['source'] ?? 'organization'))),
        'updated_at' => gmdate('c'),
    ]);
    if ($status === 'Invited' && empty($memberships[$key]['invited_at'])) {
        $memberships[$key]['invited_at'] = gmdate('c');
    }
    if ($status === 'Active' && empty($memberships[$key]['activated_at'])) {
        $memberships[$key]['activated_at'] = gmdate('c');
    }
    if ($status === 'Archived' && empty($memberships[$key]['archived_at'])) {
        $memberships[$key]['archived_at'] = gmdate('c');
    }
    if ($status === 'Transferred') {
        $memberships[$key]['transferred_to_organization_id'] = normalize_organization_id((string) ($input['transferred_to_organization_id'] ?? ''));
    }

    write_organization_student_memberships($memberships);
    if (($input['send_invite'] ?? false) && $studentEmail !== '') {
        send_organization_student_invitation_email($studentEmail, $organizationId);
    }
    audit_log_event($admin['id'], $admin['role'], $organizationId, 'organization_student.membership.upsert', 'student_membership', $key, true, [
        'student_id' => $studentId,
        'student_email_hash' => $studentEmail !== '' ? hash('sha256', $studentEmail) : '',
        'status' => $status,
    ]);
    return ['ok' => true, 'key' => $key, 'membership' => $memberships[$key]];
}

function update_organization_student_membership(array $admin, string $membershipKey, array $updates): bool {
    $organizationId = normalize_organization_id((string) ($admin['organization_id'] ?? ''));
    $membership = organization_student_membership($organizationId, $membershipKey);
    if ($membership === null) {
        audit_log_event($admin['id'], $admin['role'], $organizationId, 'organization_student.membership.update', 'student_membership', $membershipKey, false, ['reason' => 'cross_org_or_missing']);
        return false;
    }
    $memberships = organization_student_memberships();
    $existing = is_array($memberships[$membershipKey] ?? null) ? $memberships[$membershipKey] : $membership;
    $status = array_key_exists('status', $updates) ? normalize_membership_status((string) $updates['status']) : (string) ($existing['status'] ?? 'Active');
    $memberships[$membershipKey] = array_merge($existing, [
        'status' => $status,
        'group' => clean_text((string) ($updates['group'] ?? ($existing['group'] ?? ''))),
        'coach' => clean_text((string) ($updates['coach'] ?? ($existing['coach'] ?? ''))),
        'teacher' => clean_text((string) ($updates['teacher'] ?? ($existing['teacher'] ?? ''))),
        'moderator' => clean_text((string) ($updates['moderator'] ?? ($existing['moderator'] ?? ''))),
        'notes' => clean_text((string) ($updates['notes'] ?? ($existing['notes'] ?? ''))),
        'updated_at' => gmdate('c'),
    ]);
    if ($status === 'Archived' && empty($memberships[$membershipKey]['archived_at'])) {
        $memberships[$membershipKey]['archived_at'] = gmdate('c');
    }
    if ($status === 'Transferred') {
        $memberships[$membershipKey]['transferred_to_organization_id'] = normalize_organization_id((string) ($updates['transferred_to_organization_id'] ?? ($existing['transferred_to_organization_id'] ?? '')));
    }
    write_organization_student_memberships($memberships);
    audit_log_event($admin['id'], $admin['role'], $organizationId, 'organization_student.membership.update', 'student_membership', $membershipKey, true, ['status' => $status]);
    return true;
}

function master_archive_organization_student_membership(array $admin, string $membershipKey): bool {
    if (($admin['role'] ?? '') !== YUVA_ROLE_MASTER_ADMIN) {
        return false;
    }
    $memberships = organization_student_memberships();
    $existing = is_array($memberships[$membershipKey] ?? null) ? $memberships[$membershipKey] : null;
    if ($existing === null) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_student.membership.archive', 'student_membership', $membershipKey, false, ['reason' => 'missing']);
        return false;
    }

    $memberships[$membershipKey] = array_merge($existing, [
        'status' => 'Archived',
        'archived_at' => (string) (($existing['archived_at'] ?? '') ?: gmdate('c')),
        'updated_at' => gmdate('c'),
    ]);
    write_organization_student_memberships($memberships);
    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'organization_student.membership.archive', 'student_membership', $membershipKey, true, [
        'organization_id' => $existing['organization_id'] ?? '',
        'student_id' => $existing['student_id'] ?? '',
        'student_email_hash' => !empty($existing['student_email']) ? hash('sha256', normalize_email((string) $existing['student_email'])) : '',
    ]);
    return true;
}

function organization_student_progress_summary(string $studentId): array {
    $studentId = normalize_yuva_id($studentId);
    $record = student_record($studentId);
    $selection = read_json_file(topic_selections_file())[$studentId] ?? [];
    $research = read_json_file(research_file())[$studentId] ?? [];
    $aiReview = read_json_file(ai_reviews_file())[$studentId] ?? [];
    return [
        'approved' => (string) ($record['approved'] ?? 'Pending'),
        'presentations' => (string) ($record['presentations'] ?? '0'),
        'certificates' => (string) ($record['certificate_status'] ?? 'Not Ready'),
        'volunteer_hours' => (string) ($record['service_hours'] ?? '0'),
        'portfolio' => implode(', ', earned_badges($record)) ?: 'No badges yet',
        'assigned_activities' => (string) ($record['student_session_title'] ?? ''),
        'topic' => (string) ($selection['topic_title'] ?? 'No topic selected'),
        'research' => (string) ($research['status'] ?? 'No research submitted'),
        'ai_review' => (string) ($aiReview['summary'] ?? ($record['ai_feedback_summary'] ?? '')),
    ];
}

function parent_linked_students(string $parentEmail): array {
    $email = normalize_email($parentEmail);
    $links = parent_student_links()[$email] ?? [];
    $students = [];
    if (!is_array($links)) {
        return $students;
    }
    foreach ($links as $studentId => $link) {
        if (($link['status'] ?? '') !== 'active') {
            continue;
        }
        $student = find_student((string) $studentId);
        if ($student !== null) {
            $students[normalize_yuva_id((string) $studentId)] = $student;
        }
    }
    return $students;
}

function parent_can_access_student(string $parentEmail, string $studentId): bool {
    $email = normalize_email($parentEmail);
    $studentId = normalize_yuva_id($studentId);
    $link = parent_student_links()[$email][$studentId] ?? null;
    return is_array($link) && ($link['status'] ?? '') === 'active';
}

function require_parent_for_student(?string $requestedStudentId = null): array {
    $email = normalize_email((string) ($_SESSION['parent_email'] ?? ''));
    $startedAt = (int) ($_SESSION['parent_session_started_at'] ?? 0);
    if ($email === '' || $startedAt <= 0 || (time() - $startedAt) > YUVA_PARENT_SESSION_TTL_SECONDS) {
        audit_log_event(null, YUVA_ROLE_PARENT, null, 'parent.session.rejected', 'student', $requestedStudentId, false, ['reason' => 'missing_or_expired']);
        unset($_SESSION['parent_email'], $_SESSION['parent_session_started_at']);
        redirect_to('parent-login.php?status=expired');
    }

    $students = parent_linked_students($email);
    $studentId = normalize_yuva_id($requestedStudentId ?? ($_GET['id'] ?? ''));
    if ($studentId === '') {
        $studentId = (string) array_key_first($students);
    }

    if ($studentId === '' || !isset($students[$studentId]) || !parent_can_access_student($email, $studentId)) {
        audit_log_event(parent_actor_id($email), YUVA_ROLE_PARENT, null, 'parent.student_access', 'student', $studentId, false);
        http_response_code(403);
        exit('Access denied.');
    }

    $_SESSION['parent_session_started_at'] = time();
    audit_log_event(parent_actor_id($email), YUVA_ROLE_PARENT, student_organization_id($students[$studentId]), 'parent.student_access', 'student', $studentId, true);
    return ['email' => $email, 'student_id' => $studentId, 'student' => $students[$studentId], 'students' => $students];
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function rotate_csrf_token(): string {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf_token(?string $token): bool {
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && is_string($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

function registration_flash_store(array $post, string $reason): void {
    $allowed = [
        'student_first_name', 'student_last_name', 'preferred_name', 'date_of_birth',
        'grade', 'school', 'city_state', 'student_email', 'student_phone',
        'whatsapp_contact', 'parent_name', 'relationship', 'parent_email',
        'parent_phone', 'interest_other', 'join_reason', 'presentation_experience',
        'presentation_topics', 'preferred_day_1', 'preferred_time_1',
        'preferred_day_2', 'preferred_time_2', 'preferred_day_3', 'preferred_time_3',
        'suggestions', 'form_name',
    ];
    $values = [];
    foreach ($allowed as $name) {
        if (array_key_exists($name, $post) && is_scalar($post[$name])) {
            $values[$name] = (string) $post[$name];
        }
    }
    if (isset($post['interests']) && is_array($post['interests'])) {
        $values['interests'] = array_values(array_filter(
            array_map(static fn($value): string => (string) $value, $post['interests']),
            static fn(string $value): bool => $value !== ''
        ));
    }
    $_SESSION['registration_flash'] = ['reason' => $reason, 'values' => $values];
}

function registration_flash_take(): array {
    $flash = $_SESSION['registration_flash'] ?? [];
    unset($_SESSION['registration_flash']);
    return is_array($flash) ? $flash : [];
}

function portal_network_category(?string $remoteAddress): string {
    $address = trim((string) $remoteAddress);
    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
        $parts = explode('.', $address);
        return implode('.', array_slice($parts, 0, 3)) . '.0/24';
    }

    if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
        $packed = inet_pton($address);
        if (is_string($packed)) {
            return bin2hex(substr($packed, 0, 8)) . '/64';
        }
    }

    return 'unknown';
}

function portal_authentication_service(): \YuvaClub\Authentication\AuthenticationService {
    static $service = null;
    if ($service instanceof \YuvaClub\Authentication\AuthenticationService) {
        return $service;
    }

    $mode = portal_auth_mode();
    if (db_driver() !== 'sqlsrv') {
        throw new RuntimeException('Parent SQL authentication requires DB_DRIVER=sqlsrv.');
    }
    $repository = \YuvaClub\Authentication\PortalRepository::fromPdo(Database::connection());

    $adapter = new \YuvaClub\Authentication\PortalCompatibilityAdapter();
    $students = new \YuvaClub\Authentication\StudentAuthentication(
        $repository,
        $adapter,
        static fn(string $identifier): ?array =>
            find_filesystem_student_login_identity($identifier),
        static function (array $record, string $credential): bool {
            $hash = (string) ($record['password_hash'] ?? '');
            return $hash !== '' && password_verify($credential, $hash);
        },
        null,
        null,
        static fn(array $record): bool => student_approval_status(
            (string) ($record['yuva_id'] ?? $record['Yuva Club ID'] ?? ''),
            $record
        ) === \YuvaClub\Authentication\StudentApprovalResolver::APPROVED
    );
    $parents = new \YuvaClub\Authentication\ParentAuthentication(
        $repository,
        static fn(string $yuvaId): ?array => find_student($yuvaId),
        static fn(string $email): array => filesystem_parent_identities($email),
        static fn(array $record, string $credential): bool =>
            hash_equals(
                strtolower(trim((string) ($record['Parent Email'] ?? ''))),
                strtolower(trim($credential))
            ),
        null,
        null,
        $adapter
    );

    $service = new \YuvaClub\Authentication\AuthenticationService(
        $mode,
        $students,
        $parents
    );
    return $service;
}

function portal_student_login_workflow(): \YuvaClub\Authentication\StudentLoginWorkflow {
    static $workflow = null;
    if ($workflow instanceof \YuvaClub\Authentication\StudentLoginWorkflow) {
        return $workflow;
    }

    $workflow = new \YuvaClub\Authentication\StudentLoginWorkflow(
        portal_authentication_service(),
        new \YuvaClub\Authentication\LoginThrottle(
            portal_path('portal-data') . DIRECTORY_SEPARATOR . 'student-login-throttle.json'
        ),
        static fn(?string $token): bool => verify_csrf_token($token),
        static function (): void {
            session_regenerate_id(true);
        },
        static function (string $category): void {
            error_log('[portal-auth] ' . $category);
        }
    );
    return $workflow;
}

function portal_parent_login_workflow(): \YuvaClub\Authentication\ParentLoginWorkflow {
    static $workflow = null;
    if ($workflow instanceof \YuvaClub\Authentication\ParentLoginWorkflow) {
        return $workflow;
    }

    $workflow = new \YuvaClub\Authentication\ParentLoginWorkflow(
        portal_authentication_service(),
        new \YuvaClub\Authentication\LoginThrottle(Database::connection()),
        static fn(?string $token): bool => verify_csrf_token($token),
        static function (): void {
            session_regenerate_id(true);
        },
        static function (string $category): void {
            error_log('[portal-auth] ' . $category);
        },
        static function (array &$session): void {
            $session['csrf_token'] = rotate_csrf_token();
        }
    );
    return $workflow;
}

function parent_credential_service(): \YuvaClub\Authentication\ParentCredentialService {
    static $service = null;
    if (!$service instanceof \YuvaClub\Authentication\ParentCredentialService) {
        $service = new \YuvaClub\Authentication\ParentCredentialService(Database::connection());
    }
    return $service;
}

function student_credential_service(): \YuvaClub\Authentication\StudentCredentialService {
    static $service = null;
    if (!$service instanceof \YuvaClub\Authentication\StudentCredentialService) {
        $service = new \YuvaClub\Authentication\StudentCredentialService(Database::connection());
    }
    return $service;
}

function parent_authentication_throttle(): \YuvaClub\Authentication\LoginThrottle {
    return new \YuvaClub\Authentication\LoginThrottle(Database::connection());
}

/** @return array<string,mixed> */
function require_authenticated_parent(): array {
    $student = require_parent_student();
    $identity = parent_credential_service()->parentByUserId((int) ($_SESSION['parent_user_id'] ?? 0));
    if (!is_array($identity) || (int)($identity['parent_id']??0)!==(int)($_SESSION['parent_id']??0)) {
        clear_parent_authentication_session();
        redirect_to('parent-login.php?status=error');
    }
    return ['identity'=>$identity,'student'=>$student,'student_id'=>normalize_yuva_id((string)($_SESSION['parent_student_id']??''))];
}

function parent_recent_authentication_valid(int $seconds = 900): bool {
    $authenticatedAt=(int)($_SESSION['parent_authenticated_at']??0);
    return $authenticatedAt>0 && (time()-$authenticatedAt)<=$seconds;
}

function require_recent_parent_authentication(string $returnTo='parent.php'): void {
    if (!parent_recent_authentication_valid()) {
        $_SESSION['parent_recent_auth_return']=$returnTo;
        redirect_to('parent-confirm-password.php');
    }
}

function password_policy_error(string $password): string {
    if (strlen($password) < 12) {
        return 'Password must be at least 12 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must include an uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must include a lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must include a number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must include a special character.';
    }
    return '';
}

function student_password_policy_error(string $password): string {
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'Password must include an uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'Password must include a lowercase letter.';
    }
    if (!preg_match('/[0-9]/', $password)) {
        return 'Password must include a number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'Password must include a special character.';
    }
    return '';
}

function normalize_login_identifier(string $value): string {
    $value = clean_text($value);
    if (str_contains($value, '@')) {
        return strtolower($value);
    }
    return normalize_yuva_id($value);
}

function student_accounts(): array {
    return read_json_file(student_accounts_file(), []);
}

function write_student_accounts(array $accounts): void {
    write_json_file(student_accounts_file(), $accounts);
}

function create_student_account(string $yuvaId, string $studentEmail, string $parentEmail, string $password, bool $storeCredential = true): void {
    $yuvaId = normalize_yuva_id($yuvaId);
    if ($yuvaId === '' || student_password_policy_error($password) !== '') {
        return;
    }

    $accounts = student_accounts();
    $existing = $accounts[$yuvaId] ?? null;
    if (is_array($existing)) {
        $existingEmail = strtolower(trim((string) ($existing['student_email'] ?? '')));
        $requestedEmail = strtolower(trim($studentEmail));
        if ($existingEmail !== '' && $existingEmail !== $requestedEmail) {
            throw new RuntimeException('YUVA ID is already assigned to another student account.');
        }
    }
    $accounts[$yuvaId] = [
        'yuva_id' => $yuvaId,
        'student_email' => strtolower(trim($studentEmail)),
        'parent_email' => strtolower(trim($parentEmail)),
        'password_hash' => $storeCredential ? password_hash($password, PASSWORD_DEFAULT) : '',
        'status' => 'active',
        'email_verified' => false,
        'identity_onboarding_required' => true,
        'identity_onboarding_completed_at' => '',
        'created_at' => gmdate('c'),
        'updated_at' => gmdate('c'),
    ];
    write_student_accounts($accounts);
}

function student_identity_onboarding_required(string $yuvaId): bool {
    $yuvaId = normalize_yuva_id($yuvaId);
    if ($yuvaId === '') {
        return false;
    }
    $account = student_accounts()[$yuvaId] ?? null;
    return is_array($account) && ($account['identity_onboarding_required'] ?? false) === true;
}

function complete_student_identity_onboarding(string $yuvaId, string $outcome): void {
    $yuvaId = normalize_yuva_id($yuvaId);
    $outcome = in_array($outcome, ['saved', 'skipped'], true) ? $outcome : '';
    if ($yuvaId === '' || $outcome === '') {
        throw new InvalidArgumentException('A valid YUVA ID and onboarding outcome are required.');
    }
    $accounts = student_accounts();
    if (!is_array($accounts[$yuvaId] ?? null)) {
        throw new RuntimeException('Student account is unavailable.');
    }
    $accounts[$yuvaId]['identity_onboarding_required'] = false;
    $accounts[$yuvaId]['identity_onboarding_outcome'] = $outcome;
    $accounts[$yuvaId]['identity_onboarding_completed_at'] = gmdate('c');
    $accounts[$yuvaId]['updated_at'] = gmdate('c');
    write_student_accounts($accounts);
}

function find_student_account_by_identifier(string $identifier): ?array {
    $identifier = normalize_login_identifier($identifier);
    foreach (student_accounts() as $account) {
        $yuvaId = normalize_yuva_id((string) ($account['yuva_id'] ?? ''));
        $studentEmail = strtolower((string) ($account['student_email'] ?? ''));
        if ($identifier === $yuvaId || $identifier === $studentEmail) {
            return $account;
        }
    }
    return null;
}

function find_filesystem_student_login_identity(string $identifier): ?array {
    $account = find_student_account_by_identifier($identifier);
    if (
        $account === null
        || strtolower((string) ($account['status'] ?? '')) !== 'active'
    ) {
        return null;
    }

    $studentId = normalize_yuva_id((string) ($account['yuva_id'] ?? ''));
    $student = find_student($studentId);
    if ($studentId === '' || $student === null) {
        return null;
    }

    $student['yuva_id'] = $studentId;
    $student['student_email'] = (string) (
        $account['student_email']
        ?? $student['Student Email']
        ?? ''
    );
    $student['password_hash'] = (string) ($account['password_hash'] ?? '');
    return $student;
}

function login_rate_limited(string $identifier): bool {
    $identifier = normalize_login_identifier($identifier);
    $attempts = read_json_file(login_attempts_file(), []);
    $record = $attempts[$identifier] ?? [];
    $count = (int) ($record['count'] ?? 0);
    $lastAt = (int) ($record['last_at'] ?? 0);
    return $count >= 5 && (time() - $lastAt) < 900;
}

function record_login_attempt(string $identifier, bool $success): void {
    $identifier = normalize_login_identifier($identifier);
    $attempts = read_json_file(login_attempts_file(), []);
    if ($success) {
        unset($attempts[$identifier]);
        write_json_file(login_attempts_file(), $attempts);
        return;
    }
    $record = $attempts[$identifier] ?? ['count' => 0, 'last_at' => 0];
    $lastAt = (int) ($record['last_at'] ?? 0);
    $count = (time() - $lastAt) > 900 ? 0 : (int) ($record['count'] ?? 0);
    $attempts[$identifier] = [
        'count' => $count + 1,
        'last_at' => time(),
    ];
    write_json_file(login_attempts_file(), $attempts);
}

function default_hub_settings(): array {
    $defaultSchedulerEmbed = '<iframe src="https://scheduler.zoom.us/rakesh-nair-ora63i/yuva-club-1?embed=true" frameborder="0" style="width: 750px; height: 560px;"></iframe>';
    $defaultZoomUrl = 'https://us06web.zoom.us/s/82094865538#success';
    return [
        'junior_session_date' => '',
        'junior_session_start' => '',
        'junior_session_end' => '',
        'junior_session_status' => 'Closed',
        'junior_zoom_url' => $defaultZoomUrl,
        'junior_zoom_meeting_id' => '820 9486 5538',
        'junior_zoom_password' => 'Yuva2026',
        'junior_scheduler_embed' => $defaultSchedulerEmbed,
        'junior_session_title' => 'School Yuva Session',
        'senior_session_date' => '',
        'senior_session_start' => '',
        'senior_session_end' => '',
        'senior_session_status' => 'Closed',
        'senior_zoom_url' => $defaultZoomUrl,
        'senior_zoom_meeting_id' => '820 9486 5538',
        'senior_zoom_password' => 'Yuva2026',
        'senior_scheduler_embed' => $defaultSchedulerEmbed,
        'senior_session_title' => 'College Yuva Session',
        'announcements' => '',
        'recordings' => '',
        'resources' => 'Stories Library|stories.html' . "\n" . 'Topics Library|curriculum.html' . "\n" . 'Reading Resources|resources.html',
    ];
}

function student_program_group(array $student): string {
    $group = $student['Program Group'] ?? '';
    if ($group !== '') {
        if (str_contains($group, 'School')) {
            return 'junior';
        }
        if (str_contains($group, 'College')) {
            return 'senior';
        }
    }
    $age = (int) ($student['Age'] ?? 0);
    return ($age >= 18 && $age <= 21) ? 'senior' : 'junior';
}

function membership_group_label(array $student): string {
    $group = trim((string) ($student['Program Group'] ?? ''));
    $age = (int) ($student['Age'] ?? 0);
    if ($age >= 18 && $age <= 21) {
        return 'College Yuva (Ages 18-21)';
    }
    if ($age >= 13 && $age <= 17) {
        return 'School Yuva (Ages 13-17)';
    }
    if (str_contains($group, 'College')) {
        return 'College Yuva (Ages 18-21)';
    }
    if (str_contains($group, 'School')) {
        return 'School Yuva (Ages 13-17)';
    }
    return 'Yuva Club Member';
}

function rank_definitions(): array {
    return [
        'Explorer' => [
            'certificate' => 'Yuva Explorer Certificate',
            'meaning' => 'Learn and participate',
            'requirements' => 'Complete onboarding, attend sessions, join discussions, and select topics.',
        ],
        'Speaker' => [
            'certificate' => 'Yuva Speaker Certificate',
            'meaning' => 'Research and present',
            'requirements' => 'Research topics, upload notes or slides, present, and answer questions.',
        ],
        'Leader' => [
            'certificate' => 'Yuva Leader Certificate',
            'meaning' => 'Lead and organize',
            'requirements' => 'Lead discussions, support sessions, participate consistently, and receive approval.',
        ],
        'Mentor' => [
            'certificate' => 'Yuva Mentor Certificate',
            'meaning' => 'Coach and represent',
            'requirements' => 'Coach newer members, provide constructive feedback, support events, and serve the community.',
        ],
    ];
}

function challenge_stages(): array {
    return [
        'Practice Session',
        'Monthly Club Challenge',
        'Regional Challenge',
        'State Challenge',
        'National Challenge',
        'International Yuva Championship',
    ];
}

function rubric_categories(): array {
    return [
        'confidence' => 'Confidence',
        'voice_clarity' => 'Voice Clarity',
        'research_quality' => 'Research Quality',
        'organization' => 'Organization',
        'creativity' => 'Creativity',
        'visual_presentation' => 'Visual Presentation',
        'audience_engagement' => 'Audience Engagement',
        'question_handling' => 'Question Handling',
        'leadership' => 'Leadership',
        'time_management' => 'Time Management',
    ];
}

function challenge_stage(array $record): string {
    $stage = (string) ($record['challenge_stage'] ?? '');
    return in_array($stage, challenge_stages(), true) ? $stage : 'Practice Session';
}

function next_rank_name(string $rank): string {
    $ranks = array_keys(rank_definitions());
    $index = rank_order($rank);
    return $ranks[min($index + 1, count($ranks) - 1)] ?? $rank;
}

function rubric_score(array $record): int {
    $total = 0;
    foreach (array_keys(rubric_categories()) as $key) {
        $value = $record['rubric_' . $key] ?? '';
        if ($value !== '' && is_numeric($value)) {
            $total += max(0, min(10, (int) $value));
        }
    }
    return $total;
}

function rubric_completed_count(array $record): int {
    $count = 0;
    foreach (array_keys(rubric_categories()) as $key) {
        if (($record['rubric_' . $key] ?? '') !== '') {
            $count++;
        }
    }
    return $count;
}

function challenge_badges(array $record): array {
    $badges = [];
    $stage = challenge_stage($record);
    if ($stage !== 'Practice Session') {
        $badges[] = $stage;
    }
    if (rubric_score($record) >= 80) {
        $badges[] = 'Strong Presentation Score';
    }
    if (($record['finalist_status'] ?? '') === 'Finalist') {
        $badges[] = 'Challenge Finalist';
    }
    if (($record['finalist_status'] ?? '') === 'Champion') {
        $badges[] = 'Challenge Champion';
    }
    return $badges;
}

function rank_order(string $rank): int {
    return array_search($rank, array_keys(rank_definitions()), true) ?: 0;
}

function approved_rank(array $record): string {
    $rank = (string) ($record['current_rank'] ?? '');
    return array_key_exists($rank, rank_definitions()) ? $rank : 'Explorer';
}

function rank_eligibility(array $record): string {
    $attendance = (int) ($record['attendance'] ?? 0);
    $presentations = (int) ($record['presentations'] ?? 0);
    $hours = (float) ($record['service_hours'] ?? 0);

    if ($presentations >= 5 && $hours >= 10 && $attendance >= 8) {
        return 'Mentor';
    }
    if ($presentations >= 3 && $hours >= 5 && $attendance >= 5) {
        return 'Leader';
    }
    if ($presentations >= 1) {
        return 'Speaker';
    }
    return 'Explorer';
}

function group_session(array $hub, string $group): array {
    $prefix = $group === 'junior' ? 'junior' : 'senior';
    $defaults = default_hub_settings();
    $zoomUrl = trim((string) ($hub[$prefix . '_zoom_url'] ?? ''));
    $zoomMeetingId = trim((string) ($hub[$prefix . '_zoom_meeting_id'] ?? ''));
    $zoomPassword = trim((string) ($hub[$prefix . '_zoom_password'] ?? ''));
    $schedulerEmbed = trim((string) ($hub[$prefix . '_scheduler_embed'] ?? ''));

    return [
        'group_label' => $prefix === 'junior' ? 'School Yuva (Ages 13-17)' : 'College Yuva (Ages 18-21)',
        'title' => $hub[$prefix . '_session_title'] ?? '',
        'date' => $hub[$prefix . '_session_date'] ?? '',
        'start' => $hub[$prefix . '_session_start'] ?? '',
        'end' => $hub[$prefix . '_session_end'] ?? '',
        'status' => $hub[$prefix . '_session_status'] ?? 'Closed',
        'zoom_url' => $zoomUrl !== '' ? $zoomUrl : ($defaults[$prefix . '_zoom_url'] ?? ''),
        'zoom_meeting_id' => $zoomMeetingId !== '' ? $zoomMeetingId : ($defaults[$prefix . '_zoom_meeting_id'] ?? ''),
        'zoom_password' => $zoomPassword !== '' ? $zoomPassword : ($defaults[$prefix . '_zoom_password'] ?? ''),
        'scheduler_embed' => $schedulerEmbed !== '' ? $schedulerEmbed : ($defaults[$prefix . '_scheduler_embed'] ?? ''),
    ];
}

function scheduler_embed_src(string $embedCode): string {
    $embedCode = trim($embedCode);
    if ($embedCode === '') {
        return '';
    }

    if (preg_match('/src=["\']([^"\']+)["\']/i', $embedCode, $matches) === 1) {
        $src = trim(html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));
    } else {
        $src = $embedCode;
    }

    if (!str_starts_with($src, 'https://scheduler.zoom.us/')) {
        return '';
    }

    if (!str_contains($src, 'embed=true')) {
        $src .= str_contains($src, '?') ? '&embed=true' : '?embed=true';
    }

    return $src;
}

function scheduler_page_url(string $schedulerSrc): string {
    $schedulerSrc = trim($schedulerSrc);
    if (!str_starts_with($schedulerSrc, 'https://scheduler.zoom.us/')) {
        return '';
    }

    $parts = parse_url($schedulerSrc);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host']) || empty($parts['path'])) {
        return '';
    }

    $params = [];
    if (isset($parts['query'])) {
        parse_str($parts['query'], $params);
        unset($params['embed']);
    }

    $url = $parts['scheme'] . '://' . $parts['host'] . $parts['path'];
    $query = http_build_query($params);
    return $query !== '' ? $url . '?' . $query : $url;
}

function zoom_browser_join_url(string $zoomUrl): string {
    $zoomUrl = trim($zoomUrl);
    if ($zoomUrl === '') {
        return '';
    }

    if (preg_match('#/j/(\d+)#', $zoomUrl, $matches) !== 1) {
        return '';
    }

    $meetingId = $matches[1];
    $query = parse_url($zoomUrl, PHP_URL_QUERY);
    $params = [];
    if (is_string($query)) {
        parse_str($query, $params);
    }

    $browserUrl = 'https://zoom.us/wc/join/' . rawurlencode($meetingId);
    if (!empty($params['pwd'])) {
        $browserUrl .= '?pwd=' . rawurlencode((string) $params['pwd']);
    }

    return $browserUrl;
}

function hub_settings(): array {
    return array_merge(default_hub_settings(), read_json_file(hub_settings_file(), []));
}

function registration_headers(): array {
    return [
        'Submitted At',
        'Yuva Club ID',
        'Membership Type',
        'Organization Code',
        'Student First Name',
        'Student Last Name',
        'Preferred Name',
        'Date of Birth',
        'Age',
        'Program Group',
        'Grade',
        'School',
        'City/State',
        'Parent/Guardian Name',
        'Relationship',
        'Parent Email',
        'Parent Phone Number',
        'Student Email',
        'Student Phone Number',
        'WhatsApp Username / Number',
        'Interests',
        'Why Join',
        'Presentation Experience',
        'Presentation Topics',
        'Preferred Schedule',
        'Suggestions',
        'Code of Conduct Agreement',
        'Recording Agreement',
        'Parent Permission',
        'IP Address',
    ];
}

function registration_csv_path(): string {
    return portal_path('submissions') . DIRECTORY_SEPARATOR . 'registrations-current.csv';
}

function registration_csv_paths(): array {
    return [
        portal_path('submissions') . DIRECTORY_SEPARATOR . 'registrations-current.csv',
        portal_path('submissions') . DIRECTORY_SEPARATOR . 'registrations-full.csv',
        portal_path('submissions') . DIRECTORY_SEPARATOR . 'registrations.csv',
    ];
}

function repair_registration_csv_ids(string $path): void {
    if (!file_exists($path)) {
        return;
    }

    $handle = fopen($path, 'r+b');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        return;
    }

    $headers = fgetcsv($handle);
    if (!is_array($headers)) {
        flock($handle, LOCK_UN);
        fclose($handle);
        return;
    }

    $idIndex = array_search('Yuva Club ID', $headers, true);
    if ($idIndex === false) {
        flock($handle, LOCK_UN);
        fclose($handle);
        return;
    }

    $rows = [];
    $seen = [];
    $maxNumber = 0;
    $changed = false;

    while (($row = fgetcsv($handle)) !== false) {
        $id = trim((string) ($row[$idIndex] ?? ''));
        if (preg_match('/^YC-?(\d{4})-?(\d+)$/', $id, $matches) === 1) {
            $maxNumber = max($maxNumber, (int) $matches[2]);
        }
        $rows[] = $row;
    }

    foreach ($rows as &$row) {
        $id = normalize_yuva_id((string) ($row[$idIndex] ?? ''));
        if ($id === '' || isset($seen[$id])) {
            do {
                $maxNumber++;
                $id = sprintf('YC%s%03d', date('Y'), $maxNumber);
            } while (isset($seen[$id]));
            $changed = true;
        }
        if (($row[$idIndex] ?? '') !== $id) {
            $row[$idIndex] = $id;
            $changed = true;
        }
        $seen[$id] = true;
    }
    unset($row);

    if ($changed) {
        ftruncate($handle, 0);
        rewind($handle);
        fputcsv($handle, $headers);
        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }
        fflush($handle);
    }

    flock($handle, LOCK_UN);
    fclose($handle);
}

function registration_rows(): array {
    $allHeaders = registration_headers();
    $allRows = [];

    foreach (registration_csv_paths() as $path) {
        repair_registration_csv_ids($path);

        if (!file_exists($path)) {
            continue;
        }

        $handle = fopen($path, 'rb');
        if ($handle === false) {
            continue;
        }

        $headers = fgetcsv($handle);
        if (!is_array($headers)) {
            fclose($handle);
            continue;
        }

        foreach ($headers as $header) {
            if (!in_array($header, $allHeaders, true)) {
                $allHeaders[] = $header;
            }
        }

        while (($row = fgetcsv($handle)) !== false) {
            $record = ['__source_path' => $path];
            foreach ($headers as $index => $header) {
                $record[$header] = $row[$index] ?? '';
            }
            if (($record['WhatsApp Username / Number'] ?? '') === '') {
                $record['WhatsApp Username / Number'] = trim(($record['WhatsApp Username'] ?? '') . ' ' . ($record['WhatsApp Phone Number'] ?? ''));
            }
            $age = (int) ($record['Age'] ?? 0);
            if ($age >= 18 && $age <= 21) {
                $record['Program Group'] = 'College Yuva (Ages 18-21)';
            } elseif ($age >= 13 && $age <= 17) {
                $record['Program Group'] = 'School Yuva (Ages 13-17)';
            }
            $allRows[] = $record;
        }
        fclose($handle);
    }

    return ['path' => registration_csv_path(), 'headers' => $allHeaders, 'rows' => $allRows];
}

function find_registration_row(string $studentId): ?array {
    $studentId = normalize_yuva_id($studentId);
    $data = registration_rows();
    foreach ($data['rows'] as $row) {
        if (normalize_yuva_id($row['Yuva Club ID'] ?? '') === $studentId) {
            return $row;
        }
    }
    return null;
}

function editable_registration_fields(): array {
    return [
        'Membership' => ['Membership Type', 'Organization Code'],
        'Student Information & Contact' => ['Student First Name', 'Student Last Name', 'Preferred Name', 'Date of Birth', 'Age', 'Program Group', 'Grade', 'School', 'City/State', 'Student Email', 'Student Phone Number', 'WhatsApp Username / Number'],
        'Parent/Guardian Information' => ['Parent/Guardian Name', 'Relationship', 'Parent Email', 'Parent Phone Number'],
        'Participation' => ['Interests', 'Why Join', 'Presentation Experience', 'Presentation Topics', 'Preferred Schedule', 'Suggestions'],
        'Agreements' => ['Code of Conduct Agreement', 'Recording Agreement', 'Parent Permission'],
    ];
}

function update_registration_row(string $studentId, array $updates): bool {
    $data = registration_rows();
    $target = find_registration_row($studentId);
    $path = $target['__source_path'] ?? $data['path'];
    if (!file_exists($path)) {
        return false;
    }

    $handle = fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }

    $headers = fgetcsv($handle);
    if (!is_array($headers)) {
        fclose($handle);
        return false;
    }

    $rows = [];
    while (($csvRow = fgetcsv($handle)) !== false) {
        $row = [];
        foreach ($headers as $index => $header) {
            $row[$header] = $csvRow[$index] ?? '';
        }
        $rows[] = $row;
    }
    fclose($handle);
    $found = false;

    foreach (editable_registration_fields() as $fields) {
        foreach ($fields as $field) {
            if (!in_array($field, $headers, true)) {
                $headers[] = $field;
            }
        }
    }

    foreach ($rows as &$row) {
        if (normalize_yuva_id($row['Yuva Club ID'] ?? '') !== normalize_yuva_id($studentId)) {
            continue;
        }
        foreach ($updates as $field => $value) {
            if (in_array($field, $headers, true)) {
                $row[$field] = clean_text((string) $value);
            }
        }
        $found = true;
        break;
    }
    unset($row);

    if (!$found) {
        return false;
    }

    $dir = dirname($path);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $tmp = $path . '.tmp';
    $handle = fopen($tmp, 'wb');
    if ($handle === false) {
        return false;
    }

    fputcsv($handle, $headers);
    foreach ($rows as $row) {
        $csvRow = [];
        foreach ($headers as $header) {
            $csvRow[] = $row[$header] ?? '';
        }
        fputcsv($handle, $csvRow);
    }
    fclose($handle);

    return rename($tmp, $path);
}

function portal_students(): array {
    $data = registration_rows();
    $students = [];
    foreach ($data['rows'] as $student) {
        if (($student['Yuva Club ID'] ?? '') !== '') {
            $student['Yuva Club ID'] = normalize_yuva_id($student['Yuva Club ID']);
            $students[$student['Yuva Club ID']] = $student;
        }
    }
    return merge_staging_test_student($students);
}

function staging_test_student_fixture(): ?array {
    $fixture = staging_test_fixture_config();
    if ($fixture === null) {
        return null;
    }

    $student = array_fill_keys(registration_headers(), '');
    $student['Yuva Club ID'] = $fixture['student_id'];
    $student['Student First Name'] = 'Staging';
    $student['Student Last Name'] = 'Test Student';
    $student['Preferred Name'] = 'Staging';
    $student['Date of Birth'] = $fixture['student_dob'];
    $student['Age'] = (string) $fixture['student_age'];
    $student['Program Group'] = $fixture['student_program_group'];
    return $student;
}

function merge_staging_test_student(array $students): array {
    $fixture = staging_test_student_fixture();
    if ($fixture === null) {
        return $students;
    }
    $studentId = (string) $fixture['Yuva Club ID'];
    if (!array_key_exists($studentId, $students)) {
        $students[$studentId] = $fixture;
    }
    return $students;
}

function find_student(string $studentId): ?array {
    $studentId = normalize_yuva_id($studentId);
    $students = portal_students();
    return $students[$studentId] ?? null;
}

function find_authenticatable_filesystem_student(string $studentId): ?array {
    $studentId = normalize_yuva_id($studentId);
    $student = find_student($studentId);
    if ($student === null) {
        return null;
    }

    return student_approval_status($studentId, $student)
        === \YuvaClub\Authentication\StudentApprovalResolver::APPROVED
        ? $student
        : null;
}

function portal_student_approval_resolver(): \YuvaClub\Authentication\StudentApprovalResolver {
    static $resolver = null;
    if ($resolver instanceof \YuvaClub\Authentication\StudentApprovalResolver) {
        return $resolver;
    }

    $resolver = new \YuvaClub\Authentication\StudentApprovalResolver(
        database_settings_present(),
        static function (string $yuvaId, string $studentEmail): ?array {
            if (db_driver() !== 'sqlsrv') {
                throw new RuntimeException(
                    'Authoritative registration approval requires DB_DRIVER=sqlsrv.'
                );
            }

            $repository = \YuvaClub\Authentication\PortalRepository::fromPdo(
                Database::connection()
            );
            return $repository->findRegistrationApprovalByStudentIdentity(
                normalize_yuva_id($yuvaId),
                $studentEmail
            );
        },
        static fn(string $yuvaId): mixed =>
            student_record(normalize_yuva_id($yuvaId))['approved'] ?? null
    );

    return $resolver;
}

function student_approval_status(string $studentId, ?array $student = null): string {
    $studentId = normalize_yuva_id($studentId);
    $student ??= find_student($studentId);
    return portal_student_approval_resolver()->resolve(
        $studentId,
        is_array($student)
            ? (string) ($student['student_email'] ?? $student['Student Email'] ?? '')
            : ''
    );
}

function student_display_name(array $student): string {
    $preferred = $student['Preferred Name'] ?? '';
    if ($preferred !== '') {
        return $preferred;
    }
    return trim(($student['Student First Name'] ?? '') . ' ' . ($student['Student Last Name'] ?? '')) ?: 'Student';
}

function student_certificate_name(array $student): string {
    return trim(($student['Student First Name'] ?? '') . ' ' . ($student['Student Last Name'] ?? '')) ?: student_display_name($student);
}

function logged_in_student_id(): ?string {
    return $_SESSION['student_id'] ?? null;
}

function clear_student_authentication_session(): void {
    unset(
        $_SESSION['student_id'],
        $_SESSION['student_auth_source'],
        $_SESSION['student_user_id'],
        $_SESSION['student_credentials_version'],
        $_SESSION['portal_role']
    );
}

function filesystem_parent_identities(string $email): array {
    $normalizedEmail = strtolower(trim($email));
    if ($normalizedEmail === '') {
        return [];
    }

    $matches = [];
    foreach (portal_students() as $student) {
        $parentEmail = strtolower(trim((string) ($student['Parent Email'] ?? '')));
        if ($parentEmail !== '' && hash_equals($normalizedEmail, $parentEmail)) {
            $matches[] = $student;
        }
    }
    return $matches;
}

function clear_parent_authentication_session(): void {
    unset(
        $_SESSION['parent_student_id'],
        $_SESSION['parent_auth_source'],
        $_SESSION['parent_user_id'],
        $_SESSION['parent_id'],
        $_SESSION['parent_credentials_version'],
        $_SESSION['parent_authenticated_at'],
        $_SESSION['portal_role']
    );
}

function require_parent_student(): array {
    $studentId = normalize_yuva_id((string) ($_SESSION['parent_student_id'] ?? ''));
    if ($studentId === '') {
        redirect_to('parent-login.php');
    }

    if (($_SESSION['parent_auth_source'] ?? null) === 'sql') {
        $student = portal_parent_login_workflow()->revalidateSqlChildAccess($_SESSION);
    } else {
        $student = null;
    }

    if (!is_array($student)) {
        clear_parent_authentication_session();
        redirect_to('parent-login.php?status=error');
    }
    return $student;
}

function require_student(): array {
    $studentId = logged_in_student_id();
    if ($studentId === null) {
        redirect_to('portal-login.php');
    }

    $source = $_SESSION['student_auth_source'] ?? null;
    $authMode = portal_auth_mode();
    if ($source === null && in_array($authMode, ['filesystem', 'hybrid'], true)) {
        $student = find_authenticatable_filesystem_student($studentId);
    } elseif (
        $source === 'sql'
        && in_array($authMode, ['sql', 'hybrid'], true)
        && ($_SESSION['portal_role'] ?? null) === 'student'
        && is_int($_SESSION['student_user_id'] ?? null)
    ) {
        $student = portal_student_login_workflow()->revalidateSqlSession($_SESSION);
    } else {
        $student = null;
    }

    if ($student === null) {
        clear_student_authentication_session();
        redirect_to('portal-login.php?status=error');
    }

    return $student;
}

function require_student_post(): array {
    $student=require_student();
    if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||!verify_csrf_token($_POST['csrf_token']??null)){
        audit_log_event(normalize_yuva_id((string)($student['Yuva Club ID']??'')),YUVA_ROLE_STUDENT,null,'student.post.rejected',basename((string)($_SERVER['SCRIPT_NAME']??'student')),null,false,['reason'=>'csrf_or_method']);
        redirect_to('portal.php?status=security-error');
    }
    return $student;
}

function admin_password_matches(string $email, string $password): bool {
    $credentials = admin_credentials();
    $email = normalize_email($email);
    return $email === normalize_email((string) ($credentials['email'] ?? ''))
        && hash_equals((string) ($credentials['password_hash'] ?? ''), password_hash_for_admin($password));
}

function authenticate_admin_account(string $email, string $password): ?array {
    $email = normalize_email($email);
    if (admin_password_matches($email, $password)) {
        return [
            'id' => admin_actor_id(YUVA_PLATFORM_ADMIN_EMAIL),
            'email' => YUVA_PLATFORM_ADMIN_EMAIL,
            'role' => YUVA_ROLE_MASTER_ADMIN,
            'organization_id' => YUVA_PLATFORM_ORGANIZATION_ID,
            'redirect' => 'admin.php',
        ];
    }

    $organizationAdmin = organization_admin_password_matches($email, $password);
    if ($organizationAdmin !== null) {
        return [
            'id' => admin_actor_id($email),
            'email' => $email,
            'role' => YUVA_ROLE_ORGANIZATION_ADMIN,
            'organization_id' => normalize_organization_id((string) ($organizationAdmin['organization_id'] ?? '')),
            'redirect' => 'organization-admin.php',
        ];
    }

    return null;
}

function current_admin_identity(): ?array {
    if (($_SESSION['admin_logged_in'] ?? false) !== true) {
        return null;
    }

    $email = normalize_email((string) ($_SESSION['admin_email'] ?? ''));
    $role = (string) ($_SESSION['admin_role'] ?? '');
    $organizationId = (string) ($_SESSION['admin_organization_id'] ?? YUVA_PLATFORM_ORGANIZATION_ID);
    $startedAt = (int) ($_SESSION['admin_session_started_at'] ?? 0);
    if ($email === '' || $role === '' || $startedAt <= 0 || (time() - $startedAt) > YUVA_ADMIN_SESSION_TTL_SECONDS) {
        return null;
    }

    if ($role === YUVA_ROLE_ORGANIZATION_ADMIN) {
        $account = organization_admin_by_email($email);
        if ($account === null || ($account['status'] ?? '') !== 'active' || empty($account['email_verified'])) {
            return null;
        }
        $organizationId = normalize_organization_id((string) ($account['organization_id'] ?? $organizationId));
    }

    return [
        'id' => admin_actor_id($email),
        'email' => $email,
        'role' => $role,
        'organization_id' => $organizationId,
    ];
}

function require_admin(array $allowedRoles = [YUVA_ROLE_MASTER_ADMIN]): array {
    $admin = current_admin_identity();
    if ($admin === null) {
        audit_log_event(null, 'Unknown', null, 'admin.access', basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'admin')), null, false, ['reason' => 'missing_or_expired_session']);
        unset($_SESSION['admin_logged_in'], $_SESSION['admin_email'], $_SESSION['admin_role'], $_SESSION['admin_organization_id'], $_SESSION['admin_session_started_at']);
        redirect_to('admin-login.php');
    }

    if (!in_array($admin['role'], $allowedRoles, true)) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'admin.access', basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'admin')), null, false, ['reason' => 'role_denied']);
        http_response_code(403);
        exit('Access denied.');
    }

    if ($admin['role'] === YUVA_ROLE_MASTER_ADMIN && $admin['email'] !== YUVA_PLATFORM_ADMIN_EMAIL) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'admin.access', 'master_admin', $admin['email'], false, ['reason' => 'invalid_master_admin_email']);
        http_response_code(403);
        exit('Access denied.');
    }

    $_SESSION['admin_session_started_at'] = time();
    audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'admin.access', basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'admin')), null, true);
    return $admin;
}

function require_admin_post(array $allowedRoles = [YUVA_ROLE_MASTER_ADMIN]): array {
    $admin = require_admin($allowedRoles);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
        audit_log_event($admin['id'], $admin['role'], $admin['organization_id'], 'admin.post.rejected', basename((string) ($_SERVER['SCRIPT_NAME'] ?? 'admin')), null, false, ['reason' => 'csrf_or_method']);
        redirect_to('admin.php?status=security-error');
    }
    return $admin;
}

function yuva_topic_categories(): array {
    return [
        'Leadership & Inspiration' => ['Great Leaders', 'Young Changemakers', 'Nobel Prize Winners', 'Humanitarian Leaders', 'Social Reformers', 'Women Who Changed the World', 'Nelson Mandela', 'A.P.J. Abdul Kalam', 'Abraham Lincoln', 'Malala Yousafzai', 'Wangari Maathai', 'Mother Teresa'],
        'Science & Technology' => ['Space Exploration', 'Artificial Intelligence', 'Robotics', 'Medical Discoveries', 'Renewable Energy', 'Future Technologies', 'Famous Scientists', 'Great Inventors', 'Marie Curie', 'Albert Einstein', 'Ada Lovelace', 'Katherine Johnson', 'Tu Youyou', 'Sunita Williams'],
        'Business & Entrepreneurship' => ['Famous Entrepreneurs', 'Startup Stories', 'Brands That Changed the World', 'Financial Literacy', 'Marketing', 'Innovation', 'Steve Jobs', 'Elon Musk', 'Sundar Pichai', 'Walt Disney', 'Ratan Tata'],
        'History & Civilization' => ['Ancient Civilizations', 'World History', 'Historical Events', 'Great Empires', 'Archaeology', 'Ancient Wonders', 'Indus Valley Civilization', 'Ancient Egypt', 'Ancient Greece', 'Ancient Rome', 'Maya Civilization'],
        'Geography & Cultures' => ['Countries of the World', 'World Cultures', 'Languages', 'Traditions', 'Festivals', 'UNESCO World Heritage Sites', 'Yoga', 'Ayurveda', 'Sanskrit', 'Classical Music', 'Classical Dance'],
        'Architecture & Engineering' => ['Famous Buildings', 'Bridges', 'Skyscrapers', 'Ancient Architecture', 'Modern Engineering Marvels', 'Smart Cities', 'Great Wall of China', 'Taj Mahal', 'Pyramids of Giza', 'Machu Picchu', 'Angkor Wat'],
        'Environment' => ['Climate Change', 'Wildlife', 'Oceans', 'National Parks', 'Sustainability', 'Recycling', 'Biodiversity', 'Conservation'],
        'Health & Wellness' => ['Nutrition', 'Exercise', 'Mental Well-being', 'Yoga', 'Meditation', 'Healthy Habits', 'Sleep Science'],
        'Books & Literature' => ['Famous Authors', 'Classic Books', 'Children\'s Literature', 'Poetry', 'Book Reviews', 'Storytelling', 'Ramayana: Rama Accepts Exile', 'Ramayana: Sita\'s Strength', 'Ramayana: Hanuman\'s Leap to Lanka', 'Mahabharata: Bhishma\'s Great Vow', 'Mahabharata: Arjuna and the Eye of the Bird', 'Mahabharata: Krishna Guides Arjuna', 'Panchatantra: The Lion and the Clever Hare', 'Jataka Tales', 'Aesop\'s Fables'],
        'Arts & Creativity' => ['Painting', 'Music', 'Dance', 'Photography', 'Film', 'Theatre', 'Design'],
        'Sports' => ['Olympic Games', 'World Cup', 'Great Athletes', 'Teamwork', 'Sportsmanship', 'Sports Science'],
        'Digital Skills' => ['Coding', 'Cybersecurity', 'Internet Safety', 'Digital Citizenship', 'Graphic Design', 'Video Editing', 'Responsible Use of AI'],
        'Communication' => ['Public Speaking', 'Debate', 'Persuasion', 'Interview Skills', 'Storytelling', 'Body Language'],
        'Character Development' => ['Kindness', 'Integrity', 'Leadership', 'Teamwork', 'Time Management', 'Goal Setting', 'Emotional Intelligence', 'Problem Solving'],
        'Community & Service' => ['Volunteering', 'Community Projects', 'Charity', 'Civic Responsibility', 'Environmental Action', 'Doctors', 'Teachers', 'Firefighters', 'Volunteers', 'Nonprofit Leaders', 'Everyday Leaders in My Community'],
        'STEM Challenges' => ['DIY Science', 'Engineering Challenges', 'Math Puzzles', 'Coding Challenges', 'Robotics Projects'],
        'Career Exploration' => ['Doctors', 'Engineers', 'Scientists', 'Artists', 'Lawyers', 'Teachers', 'Pilots', 'Entrepreneurs', 'AI Professionals', 'Environmental Scientists'],
    ];
}

function topic_is_taken(string $title, string $studentId): bool {
    $selections = read_json_file(topic_selections_file());
    foreach ($selections as $id => $selection) {
        if ($id !== $studentId && strcasecmp($selection['topic_title'] ?? '', $title) === 0) {
            return true;
        }
    }
    return false;
}

function student_record(string $studentId): array {
    $records = read_json_file(portal_records_file());
    $defaults = [
        'approved' => 'Pending',
        'attendance' => '0',
        'presentations' => '0',
        'service_hours' => '0',
        'last_duration' => '',
        'score' => '',
        'teacher_feedback' => '',
        'certificate_status' => 'Not Ready',
        'admin_notes' => '',
        'student_session_title' => '',
        'student_session_date' => '',
        'student_session_start' => '',
        'student_session_end' => '',
        'student_session_status' => 'Closed',
        'student_zoom_url' => '',
        'student_zoom_meeting_id' => '',
        'student_zoom_password' => '',
        'current_rank' => 'Explorer',
        'rank_status' => 'Approved',
        'rank_recommendation' => '',
        'mentor_feedback' => '',
        'points' => '',
        'tokens' => '',
        'reward_status' => 'Not Yet',
        'ai_feedback_summary' => '',
        'communication_skills' => '',
        'leadership_milestones' => '',
        'challenge_stage' => 'Practice Session',
        'challenge_region' => '',
        'challenge_month' => date('Y-m'),
        'finalist_status' => 'Not Qualified',
        'award_status' => 'None',
        'judge_feedback' => '',
    ];
    foreach (array_keys(rubric_categories()) as $key) {
        $defaults['rubric_' . $key] = '';
    }
    return array_merge($defaults, $records[$studentId] ?? []);
}

function student_points(array $record): int {
    if (($record['points'] ?? '') !== '') {
        return max(0, (int) $record['points']);
    }

    $attendance = (int) ($record['attendance'] ?? 0);
    $presentations = (int) ($record['presentations'] ?? 0);
    $hours = (float) ($record['service_hours'] ?? 0);
    $score = is_numeric($record['score'] ?? '') ? (int) $record['score'] : 0;

    return max(0, ($attendance * 5) + ($presentations * 25) + ((int) round($hours * 10)) + $score + rubric_score($record));
}

function student_tokens(array $record): int {
    if (($record['tokens'] ?? '') !== '') {
        return max(0, (int) $record['tokens']);
    }

    return intdiv(student_points($record), 25);
}

function reward_level(array $record): string {
    $tokens = student_tokens($record);
    if ($tokens >= 100) {
        return 'Gold Reward';
    }
    if ($tokens >= 50) {
        return 'Silver Reward';
    }
    if ($tokens >= 20) {
        return 'Bronze Reward';
    }
    return 'Keep Growing';
}

function safety_reports(): array {
    return read_json_file(safety_reports_file(), []);
}

function ai_reviews(): array {
    return ai_review_repository()->all();
}

function ai_review_identifier(string $studentId, array $reviewRecord): string {
    $reviewId = trim((string) ($reviewRecord['review_id'] ?? ''));
    if ($reviewId !== '') {
        return $reviewId;
    }
    return hash('sha256', json_encode([
        'student_id' => normalize_yuva_id($studentId),
        'reviewed_at' => $reviewRecord['reviewed_at'] ?? '',
        'review' => $reviewRecord['review'] ?? [],
    ], JSON_UNESCAPED_SLASHES) ?: '');
}

function mark_ai_review_stale(string $studentId, string $reason): void {
    $repository = ai_review_repository();
    if ($repository instanceof \YuvaClub\AI\SqlAiReviewRepository) {
        $repository->markLatestStale($studentId, $reason);
        return;
    }
    $reviews = ai_reviews();
    if (!isset($reviews[$studentId]) || !is_array($reviews[$studentId])) {
        return;
    }
    $currentStatus = (string) ($reviews[$studentId]['status'] ?? '');
    if (str_starts_with($currentStatus, 'Stale - ')) {
        return;
    }
    $reviews[$studentId]['previous_status'] = $currentStatus;
    $reviews[$studentId]['status'] = 'Stale - ' . $reason;
    $reviews[$studentId]['stale_at'] = date('Y-m-d H:i:s');
    $reviews[$studentId]['stale_reason'] = $reason;
    write_json_file(ai_reviews_file(), $reviews);
}

function with_ai_apply_lock(callable $callback): mixed {
    ensure_portal_dirs();
    $lockPath = portal_path('portal-data') . DIRECTORY_SEPARATOR . 'ai-apply.lock';
    $handle = fopen($lockPath, 'c+');
    if ($handle === false || !flock($handle, LOCK_EX)) {
        if (is_resource($handle)) {
            fclose($handle);
        }
        throw new RuntimeException('Could not secure the AI review operation.');
    }
    try {
        return $callback();
    } finally {
        flock($handle, LOCK_UN);
        fclose($handle);
    }
}

function openai_api_key(): string {
    if (yuva_maintenance_mode()) {
        return '';
    }

    $key = trim((string) (getenv('OPENAI_API_KEY') ?: ($_SERVER['OPENAI_API_KEY'] ?? '')));
    if ($key !== '') {
        return $key;
    }

    $privateConfig = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'yuva-env.php';
    if (is_readable($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['OPENAI_API_KEY'])) {
            return trim((string) $config['OPENAI_API_KEY']);
        }
    }

    return '';
}

function openai_model_name(): string {
    $model = trim((string) (getenv('OPENAI_MODEL') ?: ($_SERVER['OPENAI_MODEL'] ?? '')));
    if ($model !== '') {
        return $model;
    }

    $privateConfig = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'yuva-env.php';
    if (is_readable($privateConfig)) {
        $config = require $privateConfig;
        if (is_array($config) && !empty($config['OPENAI_MODEL'])) {
            return trim((string) $config['OPENAI_MODEL']);
        }
    }

    return 'gpt-4.1-mini';
}

function presentation_media_file(): string {
    return portal_path('portal-data') . DIRECTORY_SEPARATOR . 'presentation-media.json';
}

function openai_transcription_model_name(): string {
    $features = app_config()['features']['ai_mentor'] ?? [];
    return trim((string) ($features['transcription_model'] ?? 'whisper-1')) ?: 'whisper-1';
}

function openai_visual_model_name(): string {
    $features = app_config()['features']['ai_mentor'] ?? [];
    return trim((string) ($features['visual_model'] ?? openai_model_name())) ?: openai_model_name();
}

function delivery_review_repository(): \YuvaClub\Delivery\SqlDeliveryReviewRepository {
    if(!database_settings_present()||!db_is_sqlsrv()) throw new RuntimeException('Delivery reviews require Azure SQL.');
    return new \YuvaClub\Delivery\SqlDeliveryReviewRepository(db());
}

function presentation_media_resolver(): \YuvaClub\Delivery\PresentationMediaResolver {
    return new \YuvaClub\Delivery\PresentationMediaResolver(portal_path('portal-uploads'));
}

function media_consent_service(): \YuvaClub\Delivery\MediaConsentService {
    if(!database_settings_present()||!db_is_sqlsrv()) throw new RuntimeException('Media consent requires Azure SQL.');
    return new \YuvaClub\Delivery\MediaConsentService(new \YuvaClub\Delivery\SqlMediaConsentRepository(db()));
}

function presentation_media_manager(): \YuvaClub\Delivery\PresentationMediaManager {
    return new \YuvaClub\Delivery\PresentationMediaManager(portal_path('portal-uploads'));
}

function media_retention_days(): ?int {
    $days=app_config()['features']['ai_mentor']['media_retention_days']??null;
    return is_int($days)&&$days>0?$days:null;
}

function media_retention_service(): \YuvaClub\Delivery\MediaRetentionService {
    return new \YuvaClub\Delivery\MediaRetentionService(
        presentation_media_file(),
        portal_path('portal-uploads'),
        static function(string $yuvaId): bool {
            if (!database_settings_present() || !db_is_sqlsrv()) return false;
            $q=db()->prepare('SELECT COUNT(*) FROM dbo.students WHERE yuva_id=:yuva_id');
            $q->execute(['yuva_id'=>$yuvaId]);
            return (int)$q->fetchColumn()===1;
        },
        static function(string $yuvaId,string $reference): bool {
            if (!database_settings_present() || !db_is_sqlsrv()) return true;
            $q=db()->prepare("SELECT COUNT(*) FROM dbo.ai_mentor_delivery_reviews WHERE yuva_id=:yuva_id AND media_reference=:reference AND status=N'Processing'");
            $q->execute(['yuva_id'=>$yuvaId,'reference'=>$reference]);
            return (int)$q->fetchColumn()>0;
        },
        static function(array $item): void {
            audit_log_event(null,'System',null,'system.presentation_media.retention','student',(string)($item['yuva_id']??''),($item['result']??'')==='deleted',[
                'run_id'=>(string)($item['run_id']??''),'media_reference'=>(string)($item['media_reference']??''),'sha256'=>(string)($item['sha256']??''),
                'uploaded_at'=>(string)($item['uploaded_at']??''),'retention_age_days'=>(int)($item['retention_age_days']??0),
                'deleted_at'=>(string)($item['deleted_at']??''),'result'=>(string)($item['result']??''),'failure_category'=>(string)($item['failure_category']??''),
            ]);
        }
    );
}

function delivery_review_service(): \YuvaClub\Delivery\DeliveryReviewService {
    return new \YuvaClub\Delivery\DeliveryReviewService(
        new \YuvaClub\Delivery\OpenAiTranscriptionProvider(openai_api_key(),openai_transcription_model_name()),
        new \YuvaClub\Delivery\OpenAiDeliveryCoachingProvider(openai_api_key(),openai_model_name()),
        new \YuvaClub\Delivery\DeliveryMetricsCalculator(),new \YuvaClub\Delivery\DeliveryPromptCatalog(),new \YuvaClub\Delivery\DeliveryReviewValidator()
    );
}

function ai_review_repository(): \YuvaClub\AI\AiReviewStore {
    if (database_settings_present() && db_is_sqlsrv()) {
        return new \YuvaClub\AI\SqlAiReviewRepository(db());
    }
    return new \YuvaClub\AI\AiReviewRepository(
        static fn(): array => read_json_file(ai_reviews_file(), []),
        static function (array $records): void {
            write_json_file(ai_reviews_file(), $records);
        }
    );
}

function ai_mentor_service(
    ?\YuvaClub\AI\AiProvider $provider = null
): \YuvaClub\AI\AiMentorService {
    $provider ??= new \YuvaClub\AI\OpenAiResponsesProvider(
        openai_api_key(),
        openai_model_name()
    );
    return new \YuvaClub\AI\AiMentorService(
        $provider,
        new \YuvaClub\AI\AiPromptCatalog(),
        new \YuvaClub\AI\AiReviewValidator(),
        ai_review_repository()
    );
}

function research_document_resolver(): \YuvaClub\Submission\ResearchDocumentResolver
{
    return new \YuvaClub\Submission\ResearchDocumentResolver(portal_path('portal-uploads'));
}

/** @param array<string, mixed> $research */
function research_document_for_student(
    string $studentId,
    array $research
): ?\YuvaClub\Submission\ResearchDocument {
    return research_document_resolver()->resolve(normalize_yuva_id($studentId), $research);
}

function ai_review_state(bool $hasResearch, array $reviewRecord): string {
    return \YuvaClub\AI\AiReviewState::fromRuntime(
        $hasResearch,
        $reviewRecord
    );
}

function ai_review_prompt(array $student, array $selection, array $research): string {
    return (new \YuvaClub\AI\AiPromptCatalog())->researchReview(
        $student,
        $selection,
        $research
    );
}

function extract_response_text(array $response): string {
    if (isset($response['output_text']) && is_string($response['output_text'])) {
        return $response['output_text'];
    }

    $parts = [];
    foreach (($response['output'] ?? []) as $output) {
        foreach (($output['content'] ?? []) as $content) {
            if (($content['type'] ?? '') === 'output_text' && isset($content['text'])) {
                $parts[] = (string) $content['text'];
            }
        }
    }

    return trim(implode("\n", $parts));
}

function ai_review_research_submission(array $student, array $selection, array $research): array {
    return ai_mentor_service()->reviewResearch($student, $selection, $research);
}

function leadership_level(array $record): string {
    return approved_rank($record);
}

function earned_badges(array $record): array {
    $badges = [];
    $presentations = (int) ($record['presentations'] ?? 0);
    $attendance = (int) ($record['attendance'] ?? 0);
    $hours = (float) ($record['service_hours'] ?? 0);

    if ($presentations >= 1) {
        $badges[] = 'First Presentation';
    }
    if ($presentations >= 5) {
        $badges[] = 'Five Presentations';
    }
    if ($presentations >= 10) {
        $badges[] = 'Master Presenter';
    }
    if ($hours >= 10) {
        $badges[] = 'Leadership Hours';
    }
    if ($attendance >= 8) {
        $badges[] = 'Consistent Attendance';
    }
    if (($record['teacher_feedback'] ?? '') !== '') {
        $badges[] = 'Feedback Reviewed';
    }

    return array_values(array_unique(array_merge($badges, challenge_badges($record))));
}

function text_lines(string $value): array {
    $lines = preg_split('/\r\n|\r|\n/', trim($value));
    return array_values(array_filter(array_map('trim', $lines ?: []), fn($line) => $line !== ''));
}

function parse_link_lines(string $value): array {
    $links = [];
    foreach (text_lines($value) as $line) {
        $parts = array_map('trim', explode('|', $line, 2));
        $links[] = [
            'title' => $parts[0],
            'url' => $parts[1] ?? '',
        ];
    }
    return $links;
}

function student_app_icon(string $name): string {
    $icons = [
        'home' => '<path d="M3 11.5 12 4l9 7.5"></path><path d="M5 10.5V20h5v-6h4v6h5v-9.5"></path>',
        'practice' => '<circle cx="12" cy="12" r="8"></circle><circle cx="12" cy="12" r="4"></circle><path d="m15 9 6-6"></path><path d="M18 3h3v3"></path>',
        'present' => '<path d="M12 2a3 3 0 0 0-3 3v7a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"></path><path d="M19 10v2a7 7 0 0 1-14 0v-2"></path><path d="M12 19v3"></path>',
        'progress' => '<path d="M4 19V9"></path><path d="M10 19V5"></path><path d="M16 19v-7"></path><path d="M22 19V2"></path>',
        'profile' => '<circle cx="12" cy="8" r="4"></circle><path d="M4 22a8 8 0 0 1 16 0"></path>',
        'award' => '<circle cx="12" cy="8" r="6"></circle><path d="M15.5 13 17 22l-5-3-5 3 1.5-9"></path>',
        'sparkles' => '<path d="m12 3-1.7 4.3L6 9l4.3 1.7L12 15l1.7-4.3L18 9l-4.3-1.7Z"></path>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path><path d="M10 21h4"></path>',
        'settings' => '<circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1-2.8 2.8-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.6v.2h-4V21a1.7 1.7 0 0 0-1-1.6 1.7 1.7 0 0 0-1.9.3l-.1.1L4.2 17l.1-.1a1.7 1.7 0 0 0 .3-1.9A1.7 1.7 0 0 0 3 14H2.8v-4H3a1.7 1.7 0 0 0 1.6-1 1.7 1.7 0 0 0-.3-1.9L4.2 7 7 4.2l.1.1A1.7 1.7 0 0 0 9 4.6a1.7 1.7 0 0 0 1-1.6v-.2h4V3a1.7 1.7 0 0 0 1 1.6 1.7 1.7 0 0 0 1.9-.3l.1-.1L19.8 7l-.1.1a1.7 1.7 0 0 0-.3 1.9 1.7 1.7 0 0 0 1.6 1h.2v4H21a1.7 1.7 0 0 0-1.6 1Z"></path>',
    ];
    $paths = $icons[$name] ?? $icons['home'];
    return '<svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round">' . $paths . '</svg>';
}

function student_app_navigation(string $className, string $label): string {
    $items = [
        ['home', 'Home', 'portal.php#app-home'],
        ['practice', 'Practice', 'portal.php#app-practice'],
        ['present', 'Present', 'portal.php#app-present'],
        ['progress', 'Journey', 'portal.php#app-progress'],
        ['profile', 'Profile', 'portal.php#app-profile'],
    ];
    $html = '<nav class="' . e($className) . '" aria-label="' . e($label) . '">';
    foreach ($items as [$key, $text, $href]) {
        $html .= '<a href="' . e($href) . '" data-app-nav="' . e($key) . '">' . student_app_icon($key) . '<span>' . e($text) . '</span></a>';
    }
    return $html . '</nav>';
}

function portal_header(string $title, bool $studentApp = false, array $localStylesheets = [], bool $horizonPublic = false): void {
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($title) . ' | Yuva Club</title>';
    echo '<meta name="description" content="Yuva Club student leadership portal.">';
    echo '<link rel="canonical" href="https://www.yuvaclub.app">';
    echo '<meta property="og:site_name" content="YUVA Club">';
    echo '<meta property="og:url" content="https://www.yuvaclub.app">';
    echo '<meta property="og:image" content="https://www.yuvaclub.app/assets/logo.png">';
    echo '<meta name="twitter:card" content="summary_large_image">';
    echo '<meta name="twitter:title" content="YUVA Club">';
    echo '<meta name="twitter:description" content="Empowering Young Minds to Learn, Lead and Inspire.">';
    echo '<meta name="twitter:image" content="https://www.yuvaclub.app/assets/logo.png">';
    echo '<script type="application/ld+json">{"@context":"https://schema.org","@type":"EducationalOrganization","name":"YUVA Club","url":"https://www.yuvaclub.app","description":"Empowering Young Minds to Learn, Lead and Inspire."}</script>';
    echo '<link rel="icon" href="/icons/favicon-32x32.png" sizes="32x32" type="image/png">';
    echo '<link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">';
    echo '<link rel="manifest" href="/manifest.webmanifest?v=20260714-pwa-install-icon">';
    echo '<meta name="theme-color" content="#5B4FD6">';
    echo '<meta name="mobile-web-app-capable" content="yes">';
    echo '<meta name="apple-mobile-web-app-capable" content="yes">';
    echo '<meta name="apple-mobile-web-app-title" content="YUVA Club">';
    echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">';
    echo '<link rel="stylesheet" href="assets/site.css?v=release-1.0.2-20260802">';
    if ($studentApp) {
        echo '<link rel="stylesheet" href="assets/student-app.css?v=1">';
    }
    foreach ($localStylesheets as $localStylesheet) {
        $localStylesheet = trim((string) $localStylesheet);
        if ($localStylesheet !== '') {
            echo '<link rel="stylesheet" href="' . e($localStylesheet) . '">';
        }
    }
    echo '<script src="assets/app.js?v=release-1.0.2-20260802" defer></script>';
    if ($studentApp) {
        echo '<script src="assets/student-app.js?v=1" defer></script>';
    }
    $bodyClass = $studentApp ? 'student-app is-loading' : ($horizonPublic ? 'horizon-home horizon-public-login' : '');
    echo '</head><body' . ($bodyClass !== '' ? ' class="' . e($bodyClass) . '"' : '') . '>';
    if ($studentApp) {
        echo '<a class="app-skip-link" href="#app-main">Skip to content</a>';
        echo '<div class="app-loading" role="status" aria-live="polite"><img src="assets/yuva-symbol.png" alt=""><span>Loading your YUVA Club app&hellip;</span></div>';
        echo '<header class="student-app-header"><a class="student-app-brand" href="portal.php#app-home"><img src="assets/yuva-symbol.png" alt=""><span><strong>YUVA</strong> Club</span></a><div class="student-app-header-actions"><span class="student-app-page-title">Leadership Journey</span><a class="student-app-profile-link" href="portal.php#app-profile" aria-label="Open My Journey">' . student_app_icon('profile') . '</a></div></header>';
        echo '<aside class="student-app-rail"><a class="student-app-rail-brand" href="portal.php#app-home"><img src="assets/logo.png" alt=""><span>YUVA <strong>Club</strong></span></a>' . student_app_navigation('student-app-rail-nav', 'Student app navigation') . '<a class="student-app-logout" href="portal-logout.php">Log out</a></aside>';
        echo '<div class="student-app-frame">';
        return;
    }
    if ($horizonPublic) {
        echo '<header class="site-header horizon-header" data-public-header><a class="brand horizon-brand" href="index.html" aria-label="YUVA Club home"><img src="assets/logo-public.webp" alt="" width="58" height="58"><span><strong>YUVA</strong> Club</span></a>';
        echo '<button class="public-menu-button" type="button" aria-expanded="false" aria-controls="public-navigation"><span class="sr-only">Open navigation</span><span aria-hidden="true"></span><span aria-hidden="true"></span><span aria-hidden="true"></span></button>';
        echo '<nav class="nav horizon-nav" id="public-navigation" aria-label="Main navigation"><a href="index.html">Home</a><a href="programs.html">Programs</a><a href="programs.html#how-it-works">How It Works</a><a href="resources.html">Resources</a><a href="about.html">About</a><details class="public-login-menu"><summary>Login <span aria-hidden="true">▾</span></summary><div class="public-login-panel"><a href="portal-login.php"><strong>Student Portal</strong><span>Continue your leadership journey</span></a><a href="parent-login.php"><strong>Parent Portal</strong><span>See how your child is growing</span></a><a href="admin-login.php"><strong>Organization Admin</strong><span>Manage your organization</span></a><a href="admin-login.php"><strong>Master Admin</strong><span>Manage the YUVA platform</span></a></div></details><a class="nav-register" href="registration.php">Register</a></nav></header>';
        return;
    }
    echo '<header class="site-header"><a class="brand" href="index.html" aria-label="Yuva Club home"><img src="assets/logo.png" alt="Yuva Club logo" width="78" height="78"><span>Yuva Club</span></a>';
    echo '<nav class="nav" aria-label="Main navigation"><a href="index.html">Home</a><a href="programs.html">Programs</a><a href="curriculum.html">Topics</a><a href="challenges.html">Challenge</a><a href="app.html">App</a><a class="nav-register" href="registration.php">Register</a><details class="signin-menu"><summary>Sign In</summary><div><a href="portal-login.php">Student</a><a href="parent-login.php">Parent</a><a href="admin-login.php">Admin</a></div></details></nav></header>';
}

function portal_footer(bool $studentApp = false, bool $horizonPublic = false): void {
    if ($studentApp) {
        echo '</div>' . student_app_navigation('student-app-bottom-nav', 'Student app navigation') . '</body></html>';
        return;
    }
    if ($horizonPublic) {
        echo '<footer class="site-footer horizon-footer"><div class="horizon-container footer-grid"><div class="footer-brand"><a class="brand horizon-brand" href="index.html" aria-label="YUVA Club home"><img src="assets/logo-public.webp" alt="" width="54" height="54"><span><strong>YUVA</strong> Club</span></a><p>Building Tomorrow&rsquo;s Leaders, One Voice at a Time.</p><strong class="footer-motto">Discover. Communicate. Lead. Inspire.</strong></div><div><h2>Explore</h2><a href="programs.html">Programs</a><a href="programs.html#how-it-works">How It Works</a><a href="resources.html">Resources</a><a href="about.html">About</a><a href="faq.html">FAQ</a></div><div><h2>Join</h2><a href="registration.php">Register</a><a href="partners.html">Partner With YUVA</a><a href="portal-login.php">Student Portal</a><a href="parent-login.php">Parent Portal</a></div><div><h2>Trust</h2><a href="privacy.html">Privacy Policy</a><a href="terms.html">Terms of Service</a><a href="safety.html">Child Safety</a><a href="safety.html">Accessibility</a><a href="contact.html">Contact</a></div></div><div class="horizon-container footer-bottom"><p>&copy; 2026 YUVA Club. All rights reserved.</p><p>YUVA Club &middot; Lead. Communicate. Think. Impact.</p></div></footer></body></html>';
        return;
    }
    echo '
  <footer class="site-footer">
    <div>
      <strong>YUVA Club</strong>
      <p>Empowering Young Minds to Learn, Lead and Inspire.</p>
      <p>&copy; 2026 YUVA Club. All Rights Reserved.</p>
      <p><a href="privacy.html">Privacy Policy</a> <a href="terms.html">Terms of Service</a> <a href="consent.html">Consent Policy</a> <a href="safety.html">Safety Guidelines</a> <a href="contact.html">Contact</a></p>
    </div>
  </footer></body></html>';
}
