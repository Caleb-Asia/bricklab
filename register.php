<?php

require_once __DIR__ . '/includes/auth.php';
redirect_authenticated_user();
require_once __DIR__ . '/config/database.php';

$pageTitle = 'Create account';
$errorMessage = '';
$fullName = '';
$username = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $fullName = trim(request_string($_POST['full_name'] ?? null));
    $email = strtolower(trim(request_string($_POST['email'] ?? null)));
    $password = request_string($_POST['password'] ?? null);
    $passwordConfirmation = request_string($_POST['password_confirmation'] ?? null);
    $fullNameLength = preg_match_all('/./us', $fullName);

    if (!csrf_token_is_valid($_POST['_csrf'] ?? null)) {
        http_response_code(400);
        $errorMessage = 'Your session expired. Refresh the page and try again.';
    } elseif ($fullNameLength === false || $fullNameLength === 0 || $fullNameLength > 150) {
        $errorMessage = 'Enter your full name using no more than 150 characters.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $errorMessage = 'Enter a valid email address no longer than 100 characters.';
    } elseif (strlen($password) < 12) {
        $errorMessage = 'Choose a password with at least 12 characters.';
    } elseif (!hash_equals($password, $passwordConfirmation)) {
        $errorMessage = 'The password confirmation does not match.';
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);

        if ($passwordHash === false) {
            error_log('BrickLab could not hash a new account password.');
            http_response_code(500);
            $errorMessage = 'Account creation is temporarily unavailable. Please try again later.';
        } else {
            $maximumIdentifierAttempts = 10;
            $identifierRetryExhausted = true;

            try {
                $insertStatement = $pdo->prepare(
                    'INSERT INTO users (full_name, username, brick_id, email, password_hash)
                    VALUES (:full_name, :username, :brick_id, :email, :password_hash)'
                );

                for ($attempt = 0; $attempt < $maximumIdentifierAttempts; $attempt++) {
                    try {
                        $username = 'builder_' . strtolower(bin2hex(random_bytes(6)));
                        $brickId = 'BRK-' . strtoupper(bin2hex(random_bytes(6)));
                    } catch (Throwable $exception) {
                        error_log('BrickLab could not generate new account identifiers.');
                        http_response_code(500);
                        $errorMessage = 'Account creation is temporarily unavailable. Please try again later.';
                        $identifierRetryExhausted = false;
                        break;
                    }

                    try {
                        $insertStatement->execute([
                            'full_name' => $fullName,
                            'username' => $username,
                            'brick_id' => $brickId,
                            'email' => $email,
                            'password_hash' => $passwordHash,
                        ]);

                        session_regenerate_id(true);
                        $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                        $_SESSION['username'] = $username;
                        set_flash_message('success', 'Your account is ready. Create your first build.');
                        header('Location: /bricklab/projects.php', true, 303);
                        exit;
                    } catch (PDOException $exception) {
                        $sqlState = (string) ($exception->errorInfo[0] ?? $exception->getCode());

                        if ($sqlState === '23000') {
                            $emailCheck = $pdo->prepare(
                                'SELECT id FROM users WHERE email = :email LIMIT 1'
                            );
                            $emailCheck->execute(['email' => $email]);
                            if ($emailCheck->fetchColumn() !== false) {
                                $errorMessage = 'That email address is already in use.';
                                $identifierRetryExhausted = false;
                                break;
                            }

                            continue;
                        }

                        error_log('BrickLab account creation failed: ' . $exception->getMessage());
                        http_response_code(500);
                        $errorMessage = 'Account creation is temporarily unavailable. Please try again later.';
                        $identifierRetryExhausted = false;
                        break;
                    }
                }
            } catch (PDOException $exception) {
                error_log('BrickLab account creation failed: ' . $exception->getMessage());
                http_response_code(500);
                $errorMessage = 'Account creation is temporarily unavailable. Please try again later.';
                $identifierRetryExhausted = false;
            }

            if ($identifierRetryExhausted) {
                error_log('BrickLab account creation exhausted generated identifier retries.');
                http_response_code(500);
                $errorMessage = 'Account creation is temporarily unavailable. Please try again later.';
            }
        }
    }
}

$authHeadline = 'Your next idea starts here.';
$authScene = 'progress';
require __DIR__ . '/includes/auth-header.php';
?>
            <p class="section-kicker">START BUILDING</p>
            <h1 id="auth-title">Create your account</h1>
            <p class="auth-description">Make a BrickLab account to save and track your builds.</p>

            <?php if ($errorMessage !== ''): ?>
                <p class="form-notice form-notice-error" role="alert">
                    <?= escape_html($errorMessage) ?>
                </p>
            <?php endif; ?>

            <form class="auth-form" method="post" action="/bricklab/register.php">
                <input type="hidden" name="_csrf" value="<?= escape_html(csrf_token()) ?>">

                <label for="full_name">Full Name</label>
                <input
                    id="full_name"
                    name="full_name"
                    type="text"
                    autocomplete="name"
                    maxlength="150"
                    value="<?= escape_html($fullName) ?>"
                    required
                >

                <label for="email">Email</label>
                <input
                    id="email"
                    name="email"
                    type="email"
                    autocomplete="email"
                    maxlength="100"
                    value="<?= escape_html($email) ?>"
                    required
                >

                <label for="password">Password</label>
                <div class="auth-password-field">
                    <input
                        id="password"
                        name="password"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                        required
                    >
                    <button
                        class="auth-password-toggle"
                        type="button"
                        aria-controls="password"
                        aria-label="Show password"
                        aria-pressed="false"
                        data-password-toggle
                    >Show</button>
                </div>

                <label for="password_confirmation">Confirm password</label>
                <div class="auth-password-field">
                    <input
                        id="password_confirmation"
                        name="password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        minlength="12"
                        required
                    >
                    <button
                        class="auth-password-toggle"
                        type="button"
                        aria-controls="password_confirmation"
                        aria-label="Show password"
                        aria-pressed="false"
                        data-password-toggle
                    >Show</button>
                </div>

                <button class="btn btn-primary" type="submit">Create account</button>
            </form>

            <p class="auth-switch">
                Already have an account?
                <a href="/bricklab/login.php">Sign in</a>
            </p>
<?php require __DIR__ . '/includes/auth-footer.php'; ?>
