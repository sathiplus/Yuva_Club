<?php
declare(strict_types=1);

require_once __DIR__ . '/portal-lib.php';
require_once __DIR__ . '/backend/database.php';
require_once __DIR__ . '/backend/repositories.php';

if (isset($_GET['health'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    $response = [
        'ok' => false,
        'app' => 'Yuva Club',
        'database_configured' => database_settings_present(),
        'database_connected' => false,
        'database_driver' => db_driver(),
        'checked_at' => gmdate('c'),
    ];

    if (!database_settings_present()) {
        $response['message'] = 'Database App Settings are not configured.';
        echo json_encode($response, JSON_PRETTY_PRINT);
        exit;
    }

    try {
        $stmt = db()->query('SELECT COUNT(*) AS program_count FROM programs');
        $row = $stmt->fetch();
        $response['ok'] = true;
        $response['database_connected'] = true;
        $response['program_count'] = (int) ($row['program_count'] ?? 0);
        $response['message'] = 'Database connection is healthy.';
    } catch (Throwable $error) {
        http_response_code(500);
        $response['message'] = 'Database connection failed.';
    }

    echo json_encode($response, JSON_PRETTY_PRINT);
    exit;
}

$notificationEmail = 'support@yuvaclub.app';
$studentIdYear = '2026';

function registration_validation_redirect(string $reason, bool $preserve = true): never {
    if ($preserve) {
        registration_flash_store($_POST, $reason);
    }
    unset($_SESSION['csrf_token']);
    header('Location: registration.php?status=error&reason=' . urlencode($reason));
    exit;
}

function clean_email(string $value): string {
    return filter_var(trim($value), FILTER_SANITIZE_EMAIL) ?: '';
}

function checked_value(string $name): string {
    return isset($_POST[$name]) ? 'Yes' : 'No';
}

function checked_bool(string $name): bool {
    return isset($_POST[$name]);
}

function next_yuva_id_from_paths(array $csvPaths, string $year): string {
    $next = 1;

    foreach ($csvPaths as $csvPath) {
        if (!file_exists($csvPath) || ($handle = fopen($csvPath, 'rb')) === false) {
            continue;
        }

        $header = fgetcsv($handle);
        $idIndex = is_array($header) ? array_search('Yuva Club ID', $header, true) : false;

        while (($row = fgetcsv($handle)) !== false) {
            if ($idIndex !== false && isset($row[$idIndex]) && preg_match('/^YC-?' . preg_quote($year, '/') . '-?(\d+)$/', $row[$idIndex], $matches)) {
                $next = max($next, ((int) $matches[1]) + 1);
            } else {
                $next++;
            }
        }

        fclose($handle);
    }

    return sprintf('YC%s%03d', $year, $next);
}

function append_registration_row(string $csvPath, array $headers, array $row, string $year, array $idScanPaths): string {
    $dir = dirname($csvPath);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $handle = fopen($csvPath, 'c+');
    if ($handle === false) {
        return '';
    }

    if (!flock($handle, LOCK_EX)) {
        fclose($handle);
        return '';
    }

    clearstatcache(true, $csvPath);
    $isNewFile = filesize($csvPath) === 0;
    if ($isNewFile) {
        fputcsv($handle, $headers);
    }

    $studentId = clean_text((string) ($row[1] ?? ''));
    if ($studentId === '') {
        $studentId = next_yuva_id_from_paths($idScanPaths, $year);
    }
    $row[1] = $studentId;
    fseek($handle, 0, SEEK_END);
    fputcsv($handle, $row);
    fflush($handle);
    flock($handle, LOCK_UN);
    fclose($handle);

    return $studentId;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: registration.php');
    exit;
}

if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
    header('Location: registration.php?status=security-error');
    exit;
}

$studentFirstName = clean_text($_POST['student_first_name'] ?? '');
$studentLastName = clean_text($_POST['student_last_name'] ?? '');
$membershipType = 'individual';
$organizationCode = '';
$preferredName = clean_text($_POST['preferred_name'] ?? '');
$dateOfBirth = clean_text($_POST['date_of_birth'] ?? '');
$age = '';
$programGroup = '';
$grade = clean_text($_POST['grade'] ?? '');
$school = clean_text($_POST['school'] ?? '');
$cityState = clean_text($_POST['city_state'] ?? '');

$parentName = clean_text($_POST['parent_name'] ?? '');
$relationship = clean_text($_POST['relationship'] ?? '');
$parentEmail = clean_email($_POST['parent_email'] ?? '');
$parentPhone = clean_text($_POST['parent_phone'] ?? '');

$studentEmail = clean_email($_POST['student_email'] ?? '');
$organizationInvitationToken = trim((string) ($_POST['organization_invitation_token'] ?? ''));
$organizationInvitation = $organizationInvitationToken !== ''
    ? organization_membership_service()->tokenRecord($organizationInvitationToken, 'StudentAccept')
    : null;
if ($organizationInvitationToken !== '' && $organizationInvitation === null) {
    registration_validation_redirect('invalid-organization-invitation');
}
$studentPhone = clean_text($_POST['student_phone'] ?? '');
$whatsappContact = clean_text($_POST['whatsapp_contact'] ?? '');
$accountPassword = (string) ($_POST['account_password'] ?? '');
$accountPasswordConfirm = (string) ($_POST['account_password_confirm'] ?? '');
$passwordError = student_password_policy_error($accountPassword);

if ($passwordError !== '' || !hash_equals($accountPassword, $accountPasswordConfirm)) {
    registration_flash_store($_POST, $passwordError !== '' ? 'weak-password' : 'password-mismatch');
    unset($_SESSION['csrf_token']);
    header('Location: registration.php?status=password-error');
    exit;
}

$interestValues = $_POST['interests'] ?? [];
$interests = [];
if (is_array($interestValues)) {
    foreach ($interestValues as $interest) {
        $cleanInterest = clean_text((string) $interest);
        if ($cleanInterest !== '') {
            $interests[] = $cleanInterest;
        }
    }
}
$interestOther = clean_text($_POST['interest_other'] ?? '');
if ($interestOther !== '') {
    $interests[] = 'Other: ' . $interestOther;
}
$interestsText = implode(', ', $interests);

$joinReason = clean_text($_POST['join_reason'] ?? '');
$presentationExperience = clean_text($_POST['presentation_experience'] ?? '');
$presentationTopics = clean_text($_POST['presentation_topics'] ?? '');
$suggestions = clean_text($_POST['suggestions'] ?? '');

$birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $dateOfBirth);
$birthErrors = DateTimeImmutable::getLastErrors();
if ($birthDate === false || ($birthErrors !== false && ($birthErrors['warning_count'] > 0 || $birthErrors['error_count'] > 0)) || $birthDate->format('Y-m-d') !== $dateOfBirth) {
    registration_validation_redirect('invalid-or-missing-age');
}
$today = new DateTimeImmutable('today');
$ageNumber = (int) $birthDate->diff($today)->y;
$age = (string) $ageNumber;
if ($ageNumber < 13) {
    registration_validation_redirect('age-below-minimum');
}
if ($ageNumber > 21) {
    registration_validation_redirect('age-above-maximum');
}
$programGroup = $ageNumber >= 18 ? 'College Yuva (Ages 18-21)' : 'School Yuva (Ages 13-17)';

$agreeCode = checked_value('agree_code');
$agreeRecording = checked_value('agree_recording');
$agreeParentPermission = checked_value('agree_parent_permission');

$schedule = [];
for ($i = 1; $i <= 3; $i++) {
    $day = clean_text($_POST["preferred_day_$i"] ?? '');
    $time = clean_text($_POST["preferred_time_$i"] ?? '');

    if ($day !== '' && $time !== '') {
        $schedule[] = "Availability $i: $day at $time";
    } elseif ($day !== '' || $time !== '') {
        registration_validation_redirect('incomplete-schedule-pair');
    }
}
$scheduleText = implode(' | ', $schedule);

$requiredFields = [
    $studentFirstName,
    $studentLastName,
    $dateOfBirth,
    $programGroup,
    $grade,
    $school,
    $cityState,
    $parentName,
    $relationship,
    $parentEmail,
    $parentPhone,
    $joinReason,
    $presentationExperience,
    $presentationTopics,
];

if (
    in_array('', $requiredFields, true)
) {
    registration_validation_redirect('missing-required-field');
}

if ($agreeCode !== 'Yes' || $agreeRecording !== 'Yes' || $agreeParentPermission !== 'Yes') {
    registration_validation_redirect('missing-agreement');
}

$submittedAt = date('Y-m-d H:i:s');
$ipAddress = $_SERVER['REMOTE_ADDR'] ?? '';
$dataDir = portal_path('submissions');

if (!is_dir($dataDir)) {
    mkdir($dataDir, 0755, true);
}

$headers = [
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

$row = [
    $submittedAt,
    '',
    $membershipType === 'organization' ? 'Join Organization' : 'Individual Membership',
    $organizationCode,
    $studentFirstName,
    $studentLastName,
    $preferredName,
    $dateOfBirth,
    $age,
    $programGroup,
    $grade,
    $school,
    $cityState,
    $parentName,
    $relationship,
    $parentEmail,
    $parentPhone,
    $studentEmail,
    $studentPhone,
    $whatsappContact,
    $interestsText,
    $joinReason,
    $presentationExperience,
    $presentationTopics,
    $scheduleText,
    $suggestions,
    $agreeCode,
    $agreeRecording,
    $agreeParentPermission,
    $ipAddress,
];

$csvPath = $dataDir . DIRECTORY_SEPARATOR . 'registrations-current.csv';
$fullCsvPath = $dataDir . DIRECTORY_SEPARATOR . 'registrations-full.csv';
$legacyCsvPath = $dataDir . DIRECTORY_SEPARATOR . 'registrations.csv';
$idScanPaths = [$csvPath, $fullCsvPath, $legacyCsvPath];
$studentId = '';
$registrationId = null;
$storedInDatabase = false;

if (database_settings_present()) {
    try {
        $registrationInput = [
            'student_first_name' => $studentFirstName,
            'student_last_name' => $studentLastName,
            'preferred_name' => $preferredName,
            'date_of_birth' => $dateOfBirth,
            'age' => $age,
            'grade' => $grade,
            'school' => $school,
            'city_state' => $cityState,
            'parent_name' => $parentName,
            'relationship' => $relationship,
            'parent_email' => $parentEmail,
            'parent_phone' => $parentPhone,
            'student_email' => $studentEmail,
            'student_phone' => $studentPhone,
            'whatsapp_contact' => $whatsappContact,
            'interests' => $interestsText,
            'why_join' => $joinReason,
            'presentation_experience' => $presentationExperience,
            'presentation_topics' => $presentationTopics,
            'preferred_schedule' => $scheduleText,
            'suggestions' => $suggestions,
            'code_of_conduct_agreed' => checked_bool('agree_code'),
            'recording_agreed' => checked_bool('agree_recording'),
            'parent_permission_granted' => checked_bool('agree_parent_permission'),
            'ip_address' => $ipAddress,
            'student_password_hash' => db_is_sqlsrv() ? password_hash($accountPassword, PASSWORD_DEFAULT) : null,
        ];
        if (db_is_sqlsrv()) {
            $registration = create_registration_with_reserved_yuva_id($registrationInput);
            $registrationId = $registration['registration_id'];
            $studentId = $registration['reserved_yuva_id'];
        } else {
            $registrationId = create_registration($registrationInput);
        }
        if ($organizationInvitation !== null && !organization_membership_service()->attachRegistration(
            $organizationInvitationToken,
            $registrationId,
            $studentEmail
        )) {
            throw new RuntimeException('Organization invitation could not be attached safely.');
        }
        if ($studentId !== '') {
            $row[1] = $studentId;
        }
        $studentId = append_registration_row($csvPath, $headers, $row, $studentIdYear, $idScanPaths);
        if ($studentId === '') {
            throw new RuntimeException('Portal registration sync failed.');
        }
        $row[1] = $studentId;
        append_registration_row($fullCsvPath, $headers, $row, $studentIdYear, $idScanPaths);
        create_student_account($studentId, $studentEmail, $parentEmail, $accountPassword, !db_is_sqlsrv());
        create_parent_account($parentEmail, $accountPassword, $studentId);
        $storedInDatabase = true;
    } catch (Throwable $error) {
        error_log('Yuva Club database registration failed: ' . $error->getMessage());
        registration_flash_store($_POST, 'persistence-failure');
        unset($_SESSION['csrf_token']);
        header('Location: registration.php?status=error&reason=persistence-failure');
        exit;
    }
} else {
    $studentId = append_registration_row($csvPath, $headers, $row, $studentIdYear, $idScanPaths);
}

if ($studentId === '') {
    registration_flash_store($_POST, 'empty-generated-student-id');
    unset($_SESSION['csrf_token']);
    header('Location: registration.php?status=error&reason=empty-generated-student-id');
    exit;
}

if (!$storedInDatabase) {
    $row[1] = $studentId;
    append_registration_row($fullCsvPath, $headers, $row, $studentIdYear, $idScanPaths);
    create_student_account($studentId, $studentEmail, $parentEmail, $accountPassword);
    create_parent_account($parentEmail, $accountPassword, $studentId);
}

if ($storedInDatabase && is_numeric($registrationId)) {
    try {
        log_beta_event('beta.registration_completed', null, 'registration', (int) $registrationId);
    } catch (Throwable $error) {
        error_log('YUVA Beta registration completion measurement unavailable correlation=' . bin2hex(random_bytes(12)) . ' exception_type=' . get_class($error));
    }
}
unset($_SESSION['beta_registration_started'], $_SESSION['beta_registration_funnel_id']);

if ($notificationEmail !== '' && !yuva_maintenance_mode()) {
    $registrationReference = $storedInDatabase ? ($studentId . ' / Registration #' . (string) $registrationId) : $studentId;
    $subject = "New Yuva Club Registration: $registrationReference";
    $message = "New Yuva Club registration:\n\n"
        . "Yuva Club ID: $studentId\n"
        . ($storedInDatabase ? "Database Registration ID: $registrationId\n" : '')
        . "Submitted At: $submittedAt\n\n"
        . "Membership Type: " . ($membershipType === 'organization' ? 'Join Organization' : 'Individual Membership') . "\n"
        . "Organization Code: $organizationCode\n\n"
        . "Student: $studentFirstName $studentLastName\n"
        . "Preferred Name: $preferredName\n"
        . "Date of Birth: $dateOfBirth\n"
        . "Age: $age\n"
        . "Program Group: $programGroup\n"
        . "Grade: $grade\n"
        . "School: $school\n"
        . "City/State: $cityState\n\n"
        . "Parent/Guardian: $parentName\n"
        . "Relationship: $relationship\n"
        . "Parent Email: $parentEmail\n"
        . "Parent Phone: $parentPhone\n\n"
        . "Student Email: $studentEmail\n"
        . "Student Phone: $studentPhone\n"
        . "WhatsApp Username / Number: $whatsappContact\n\n"
        . "Interests: $interestsText\n"
        . "Why Join: $joinReason\n"
        . "Presentation Experience: $presentationExperience\n"
        . "Presentation Topics: $presentationTopics\n"
        . "Availability Preferences: $scheduleText\n"
        . "Suggestions: $suggestions\n\n"
        . "Code of Conduct Agreement: $agreeCode\n"
        . "Recording Agreement: $agreeRecording\n"
        . "Parent Permission: $agreeParentPermission\n";
    send_yuva_email($notificationEmail, $subject, $message, $parentEmail);
}

$query = $storedInDatabase
    ? 'status=success&id=' . urlencode($studentId) . '&registration=' . urlencode((string) $registrationId)
    : 'status=success&id=' . urlencode($studentId);
unset($_SESSION['organization_membership_registration_token']);
header('Location: registration.php?' . $query);
exit;
