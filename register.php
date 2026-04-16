<?php
session_start();
require 'db.php';

$isAjax = isset($_POST['ajax']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $pwd      = $_POST['pwd'] ?? '';
    $pwd2     = $_POST['pwd2'] ?? '';

    // Fallback: se não vier username, usar parte antes do @
    if ($username === '' && $email !== '') {
        $username = explode('@', $email)[0];
    }

    if ($email === '') {
        $err = 'Introduz o teu e-mail.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $err = 'Introduz um e-mail válido.';
    } elseif ($pwd === '') {
        $err = 'Introduz uma senha.';
    } elseif (strlen($pwd) < 6) {
        $err = 'A senha deve ter pelo menos 6 caracteres.';
    } elseif ($pwd !== $pwd2) {
        $err = 'As senhas não coincidem.';
    } else {
        // Verificar se email já existe
        $chk = $conn->prepare('SELECT id FROM users WHERE email = ?');
        $chk->bind_param('s', $email);
        $chk->execute();
        $chk->store_result();
        $exists = $chk->num_rows > 0;
        $chk->close();

        if ($exists) {
            $err = 'Este e-mail já está registado.';
        } else {
            // Verificar se username já existe (se preenchido manualmente)
            if ($username !== '') {
                $chk2 = $conn->prepare('SELECT id FROM users WHERE username = ?');
                $chk2->bind_param('s', $username);
                $chk2->execute();
                $chk2->store_result();
                if ($chk2->num_rows > 0) {
                    $err = 'Este nome de utilizador já está em uso.';
                }
                $chk2->close();
            }

            if (!isset($err)) {
                $hash = password_hash($pwd, PASSWORD_BCRYPT);
                $stmt = $conn->prepare('INSERT INTO users (email, pwd, username) VALUES (?, ?, ?)');
                $stmt->bind_param('sss', $email, $hash, $username);

                if ($stmt->execute()) {
                    $_SESSION['uid']      = $stmt->insert_id;
                    $_SESSION['email']    = $email;
                    $_SESSION['logado']   = true;
                    $_SESSION['username'] = $username;
                    $stmt->close();

                    if ($isAjax) {
                        echo json_encode(['ok' => true]);
                        exit;
                    }
                    header('Location: index.php');
                    exit;
                } else {
                    $err = 'Erro ao criar conta. Tenta novamente.';
                    $stmt->close();
                }
            }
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
    <title>Cadastro – SpikeX</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
<div class="auth-page">
    <div class="auth-card">
        <h2>SpikeX</h2>
        <p class="subtitle">Cria a tua conta</p>

        <?php if (!empty($err)): ?>
            <p class="error"><?= htmlspecialchars($err) ?></p>
        <?php endif; ?>

        <form method="POST" action="register.php">
            <div class="field">
                <label>Nome de Utilizador</label>
                <input type="text" name="username" placeholder="o_teu_nome" required>
            </div>
            <div class="field">
                <label>E-mail</label>
                <input type="email" name="email" placeholder="seu@email.com" required>
            </div>
            <div class="field">
                <label>Senha</label>
                <input type="password" name="pwd" placeholder="••••••••" required minlength="6">
            </div>
            <div class="field">
                <label>Confirmar Senha</label>
                <input type="password" name="pwd2" placeholder="••••••••" required>
            </div>
            <button type="submit" class="submit-btn">Cadastrar</button>
        </form>

        <p class="link-row">Já tens conta? <a href="login.php">Faz login</a></p>
        <p class="link-row"><a href="index.php">← Voltar ao catálogo</a></p>
    </div>
</div>
</body>
</html>