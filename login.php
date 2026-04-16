<?php
session_start();
require 'db.php';

$isAjax = isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $pwd   = $_POST['password'] ?? '';

    // Validações
    if ($email === '') {
        $err = 'Introduz o teu e-mail.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Introduz um e-mail válido.';
    } elseif ($pwd === '') {
        $err = 'Introduz a tua senha.';
    } else {
        $stmt = $conn->prepare('SELECT id, pwd FROM users WHERE email = ?');
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $userId = null;
        $hash   = null;
        $stmt->bind_result($userId, $hash);
        $found = $stmt->fetch();
        $stmt->close();

        if (!$found) {
            // Email não existe — sugerir cadastro
            if ($isAjax) {
                echo json_encode(['ok' => false, 'error' => 'E-mail não encontrado. Ainda não tens conta?', 'suggest_register' => true]);
                exit;
            }
            $err = 'E-mail não encontrado. Ainda não tens conta?';
        } elseif (!$hash || !password_verify($pwd, (string)$hash)) {
            $err = 'Senha incorreta.';
        } else {
            $_SESSION['uid']    = $userId;
            $_SESSION['email']  = $email;
            $_SESSION['logado'] = true;

            if ($hash && password_needs_rehash((string)$hash, PASSWORD_DEFAULT)) {
                $newHash = password_hash($pwd, PASSWORD_DEFAULT);
                $upd = $conn->prepare('UPDATE users SET pwd = ? WHERE id = ?');
                $upd->bind_param('si', $newHash, $userId);
                $upd->execute();
                $upd->close();
            }

            if ($isAjax) {
                echo json_encode(['ok' => true]);
                exit;
            }
            header('Location: index.php');
            exit;
        }
    }

    if ($isAjax) {
        echo json_encode(['ok' => false, 'error' => $err ?? 'Erro desconhecido.']);
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Login – SpikeX</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card">
        <h2>SpikeX</h2>
        <p class="subtitle">Entra na tua conta</p>

        <?php if (!empty($err)): ?>
            <p class="error"><?= htmlspecialchars($err) ?></p>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <div class="field">
                <label>E-mail</label>
                <input type="email" name="email" placeholder="seu@email.com" required>
            </div>
            <div class="field">
                <label>Senha</label>
                <input type="password" name="password" placeholder="••••••••" required>
            </div>
            <button type="submit" class="submit-btn">Entrar</button>
        </form>

        <p class="link-row">Não tens conta? <a href="register.php">Cadastra-te aqui</a></p>
        <p class="link-row"><a href="index.php">← Voltar ao catálogo</a></p>
    </div>
</div>
</body>
</html>