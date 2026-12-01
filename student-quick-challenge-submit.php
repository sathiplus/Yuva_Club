<?php
declare(strict_types=1);

require __DIR__ . '/portal-lib.php';

$student = require_student();
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf_token($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Request rejected.');
}

try {
    $attemptGuid = (string) ($_POST['attempt_guid'] ?? '');
    $yuvaId = normalize_yuva_id((string) $student['Yuva Club ID']);
    quick_challenge_service()->submitAttempt(
        $yuvaId, $attemptGuid, (string) ($_POST['row_version'] ?? ''), (string) ($_POST['response_text'] ?? '')
    );
    unset($_SESSION['quick_challenge_attempt']);

    if (yuva_maintenance_mode()) {
        $_SESSION['quick_challenge_submitted_attempt'] = $attemptGuid;
        $_SESSION['competition_student_notice'] = 'Quick Challenge attempt submitted and locked. AI coaching is temporarily unavailable.';
        header('Location: portal.php#app-challenges', true, 303);
        exit;
    }

    try {
        $evaluation = quick_challenge_evaluation_service()->analyze($yuvaId, $attemptGuid);
        $completed = ($evaluation['status'] ?? '') === 'completed';
        if (!$completed) {
            $_SESSION['quick_challenge_submitted_attempt'] = $attemptGuid;
        }
        $_SESSION['competition_student_notice'] = $completed
            ? 'Quick Challenge locked. Your AI practice score is ready.'
            : 'Quick Challenge attempt submitted and locked.';
    } catch (Throwable $evaluationError) {
        $_SESSION['quick_challenge_submitted_attempt'] = $attemptGuid;
        $_SESSION['competition_student_notice'] = 'Quick Challenge attempt submitted and locked. AI coaching is temporarily unavailable.';
        error_log('YUVA quick challenge post-submit analysis failed correlation=' . bin2hex(random_bytes(12))
            . ' exception_type=' . get_class($evaluationError));
    }
} catch (Throwable $error) {
    $_SESSION['competition_student_error'] = $error instanceof InvalidArgumentException || $error instanceof RuntimeException
        ? $error->getMessage()
        : 'The Quick Challenge submission was rejected safely.';
    error_log('YUVA quick challenge submit failed correlation=' . bin2hex(random_bytes(12))
        . ' exception_type=' . get_class($error));
}

header('Location: portal.php#app-challenges', true, 303);
exit;
