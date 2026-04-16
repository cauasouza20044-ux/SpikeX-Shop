<?php
session_start();
require 'db.php';

if (empty($_SESSION['uid'])) {
    header('Location: login.php');
    exit;
}

$uid     = intval($_SESSION['uid']);
$msg     = '';
$msgType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {

    if ($_POST['action'] === 'update_name') {
        $newName = trim($_POST['username'] ?? '');
        if ($newName === '') {
            $msg = 'O nome não pode estar vazio.';
            $msgType = 'error';
        } else {
            $chk = $conn->prepare('SELECT id FROM users WHERE username = ? AND id != ?');
            $chk->bind_param('si', $newName, $uid);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) {
                $msg = 'Este nome já está em uso.';
                $msgType = 'error';
            } else {
                $upd = $conn->prepare('UPDATE users SET username = ? WHERE id = ?');
                $upd->bind_param('si', $newName, $uid);
                $upd->execute();
                $upd->close();
                $_SESSION['username'] = $newName;
                $msg = 'Nome atualizado com sucesso!';
                $msgType = 'success';
            }
            $chk->close();
        }
    }

    if ($_POST['action'] === 'update_avatar') {
        if (!empty($_FILES['avatar']) && $_FILES['avatar']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['avatar']['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
                $msg = 'Formato não suportado. Usa JPG, PNG, WEBP ou GIF.';
                $msgType = 'error';
            } elseif ($_FILES['avatar']['size'] > 5 * 1024 * 1024) {
                $msg = 'Imagem não pode exceder 5 MB.';
                $msgType = 'error';
            } else {
                $avatarDir = __DIR__ . '/image/avatars/';
                if (!is_dir($avatarDir)) mkdir($avatarDir, 0755, true);
                $avatarName = 'avatar_' . $uid . '_' . time() . '.' . $ext;
                if (move_uploaded_file($_FILES['avatar']['tmp_name'], $avatarDir . $avatarName)) {
                    $avatarPath = 'image/avatars/' . $avatarName;
                    $upd = $conn->prepare('UPDATE users SET avatar_path = ? WHERE id = ?');
                    $upd->bind_param('si', $avatarPath, $uid);
                    $upd->execute();
                    $upd->close();
                    $msg = 'Foto de perfil atualizada!';
                    $msgType = 'success';
                } else {
                    $msg = 'Erro ao guardar a imagem.';
                    $msgType = 'error';
                }
            }
        } else {
            $msg = 'Seleciona uma imagem.';
            $msgType = 'error';
        }
    }
}

// Carregar dados do utilizador
$r    = $conn->query("SELECT username, email, avatar_path, is_admin FROM users WHERE id = $uid");
$user = $r ? $r->fetch_assoc() : [];
$username   = $user['username'] ?? explode('@', ($user['email'] ?? ''))[0];
$email      = $user['email'] ?? '';
$avatarPath = $user['avatar_path'] ?? '';
$isAdmin    = !empty($user['is_admin']);

// Carregar compras
$purchases = [];
$res = $conn->query("
    SELECT p.id, p.beat_id, p.price_paid, p.created_at, p.license_type,
           b.title, b.image_path, b.bpm
    FROM purchases p
    JOIN beats b ON b.id = p.beat_id
    WHERE p.user_id = $uid
    ORDER BY p.created_at DESC
");
if ($res) {
    while ($row = $res->fetch_assoc()) {
        $purchases[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Perfil – SpikeX</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        .profile-page {
            max-width: 860px;
            margin: 0 auto;
            padding: 40px 20px 100px;
        }
        .profile-page h1 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 36px;
            letter-spacing: 3px;
            margin: 0 0 32px;
            color: white;
        }
        .profile-grid {
            display: grid;
            grid-template-columns: 300px 1fr;
            gap: 24px;
            align-items: start;
        }
        @media (max-width: 700px) { .profile-grid { grid-template-columns: 1fr; } }

        /* AVATAR CARD */
        .avatar-card {
            background: #0d0d0d;
            border: 1px solid #222;
            border-radius: 14px;
            padding: 28px 24px;
            text-align: center;
        }
        .avatar-wrapper {
            position: relative;
            width: 110px;
            height: 110px;
            margin: 0 auto 16px;
        }
        .avatar-img {
            width: 110px; height: 110px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #222;
            background: #1a1a1a;
        }
        .avatar-edit-btn {
            position: absolute;
            bottom: 2px; right: 2px;
            width: 30px; height: 30px;
            background: #007bff;
            border: 2px solid #0d0d0d;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            font-size: 13px;
            transition: background 0.2s;
        }
        .avatar-edit-btn:hover { background: #0056b3; }
        .avatar-name {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 22px; letter-spacing: 2px;
            margin: 0 0 4px; color: white;
        }
        .avatar-email { font-size: 12px; color: #555; margin: 0 0 20px; word-break: break-all; }

        /* BADGES/EMBLEMA */
        .avatar-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 11px; font-weight: 700;
            letter-spacing: 1px; text-transform: uppercase;
            background: rgba(0,123,255,0.12);
            border: 1px solid rgba(0,123,255,0.3);
            color: #007bff;
            margin-bottom: 4px;
        }
        /* Admin/SpikeX: dourado premium */
        .avatar-badge--admin {
            background: linear-gradient(135deg, rgba(240,165,0,0.15), rgba(200,120,0,0.1));
            border-color: rgba(240,165,0,0.45);
            color: #f0a500;
            box-shadow: 0 0 12px rgba(240,165,0,0.15);
        }
        /* Utilizador normal */
        .avatar-badge--user {
            background: rgba(100,100,120,0.12);
            border: 1px solid rgba(100,100,120,0.25);
            color: #888;
        }

        /* EDITAR CARD */
        .edit-card {
            background: #0d0d0d;
            border: 1px solid #222;
            border-radius: 14px;
            padding: 28px 24px;
        }
        .edit-card h3 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 20px; letter-spacing: 2px;
            margin: 0 0 20px; color: white;
        }
        .edit-card .field { display: flex; flex-direction: column; gap: 5px; margin-bottom: 16px; }
        .edit-card label { font-size: 11px; color: #888; font-weight: 700; letter-spacing: 0.8px; text-transform: uppercase; }
        .edit-card input[type="text"] {
            padding: 11px 14px;
            background: #1a1a1a;
            border: 1px solid #333;
            border-radius: 7px;
            color: white;
            font-family: 'Barlow', sans-serif;
            font-size: 14px;
            transition: border-color 0.2s;
            width: 100%; box-sizing: border-box;
        }
        .edit-card input:focus { outline: none; border-color: #007bff; }
        .edit-card .submit-btn {
            padding: 11px 20px;
            background: #007bff; color: white;
            border: none; border-radius: 7px;
            font-family: 'Barlow', sans-serif;
            font-size: 14px; font-weight: 700;
            cursor: pointer; transition: background 0.2s;
        }
        .edit-card .submit-btn:hover { background: #0056b3; }

        .profile-msg {
            padding: 10px 14px; border-radius: 7px;
            font-size: 13px; margin-bottom: 16px;
        }
        .profile-msg--success { background: rgba(40,167,69,0.1); border: 1px solid rgba(40,167,69,0.3); color: #28a745; }
        .profile-msg--error   { background: rgba(255,77,77,0.1); border: 1px solid rgba(255,77,77,0.3); color: #ff4d4d; }

        /* PURCHASES/COMPRAS */
        .purchases-section { margin-top: 32px; }
        .purchases-section h2 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px; letter-spacing: 2px; margin: 0 0 20px; color: white;
        }
        .purchases-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 16px;
        }
        .purchase-card {
            background: #0d0d0d; border: 1px solid #222;
            border-radius: 12px; overflow: hidden;
            transition: border-color 0.2s, transform 0.18s;
        }
        .purchase-card:hover { border-color: #007bff; transform: translateY(-2px); }
        .purchase-card img { width: 100%; height: 140px; object-fit: cover; display: block; }
        .purchase-card-body { padding: 14px; }
        .purchase-card-title { font-family: 'Bebas Neue', sans-serif; font-size: 17px; letter-spacing: 1px; margin: 0 0 4px; color: white; }
        .purchase-card-meta  { font-size: 11px; color: #555; margin: 0 0 6px; }
        .purchase-card-price { font-size: 13px; color: #007bff; font-weight: 700; margin-bottom: 12px; }
        .purchase-card-license {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 20px;
            font-size: 10px; font-weight: 700; letter-spacing: 0.8px;
            text-transform: uppercase;
            margin-bottom: 10px;
        }
        .license-basic    { background: rgba(100,100,100,0.15); border: 1px solid #333; color: #888; }
        .license-premium  { background: rgba(0,123,255,0.12);   border: 1px solid rgba(0,123,255,0.3); color: #007bff; }
        .license-unlimited{ background: rgba(240,165,0,0.12);   border: 1px solid rgba(240,165,0,0.3); color: #f0a500; }

        .download-btns { display: flex; flex-direction: column; gap: 6px; }
        .download-btn-sm {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            width: 100%; padding: 8px;
            background: #28a745; color: white; border: none; border-radius: 7px;
            font-family: 'Barlow', sans-serif; font-size: 12px; font-weight: 700;
            cursor: pointer; text-decoration: none; transition: background 0.2s;
        }
        .download-btn-sm:hover { background: #1e7e34; }
        .download-btn-sm--wav  { background: #0056b3; }
        .download-btn-sm--wav:hover  { background: #003d80; }
        .download-btn-sm--stems{ background: #6f42c1; }
        .download-btn-sm--stems:hover{ background: #5a32a3; }

        .no-purchases {
            text-align: center; padding: 40px; color: #444;
            background: #0d0d0d; border: 1px solid #1a1a1a;
            border-radius: 12px; font-size: 14px;
        }

        /* SESSÂO DE BEATS ADMIN */
        .mybeats-section { margin-top: 32px; }
        .mybeats-section h2 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 28px; letter-spacing: 2px; margin: 0 0 20px; color: white;
        }
        .mybeats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(220px, 1fr));
            gap: 16px;
        }
        .mybeat-card {
            background: #0d0d0d; border: 1px solid #222;
            border-radius: 12px; overflow: hidden;
            transition: border-color 0.2s, transform 0.18s;
        }
        .mybeat-card:hover { border-color: #f0a500; transform: translateY(-2px); }
        .mybeat-card img { width: 100%; height: 130px; object-fit: cover; display: block; }
        .mybeat-card-body { padding: 12px 14px; }
        .mybeat-card-title { font-family: 'Bebas Neue', sans-serif; font-size: 17px; letter-spacing: 1px; margin: 0 0 4px; color: white; }
        .mybeat-card-meta  { font-size: 11px; color: #555; margin: 0 0 6px; }
        .mybeat-card-price { font-size: 14px; color: #f0a500; font-weight: 700; margin: 0; }
        .mybeat-card-downloads { font-size: 11px; color: #444; margin: 4px 0 0; }

        /* UPLOAD MODAL AVATAR */
        #avatarModal { display: none; position: fixed; inset: 0; background: rgba(0,0,0,0.85); z-index: 999; justify-content: center; align-items: center; backdrop-filter: blur(4px); }
        #avatarModal.active { display: flex; }
        .avatar-modal-box { background: #111; border: 1px solid #222; border-radius: 14px; padding: 32px 28px; width: 100%; max-width: 360px; position: relative; animation: modalIn 0.25s ease; }
        @keyframes modalIn { from { opacity:0; transform:translateY(-20px); } to { opacity:1; transform:translateY(0); } }
        .avatar-modal-box h3 { font-family: 'Bebas Neue', sans-serif; font-size: 22px; letter-spacing: 2px; margin: 0 0 20px; color: white; }
        .avatar-drop { border: 1.5px dashed #333; border-radius: 8px; padding: 28px 14px; display: flex; flex-direction: column; align-items: center; gap: 10px; cursor: pointer; transition: border-color 0.2s, background 0.2s; color: #555; font-size: 13px; text-align: center; margin-bottom: 16px; }
        .avatar-drop:hover { border-color: #007bff; background: rgba(0,123,255,0.04); color: #aaa; }
        .avatar-drop.has-file { border-color: #28a745; background: rgba(40,167,69,0.05); color: #28a745; }
        .avatar-drop-icon { font-size: 32px; }
        .avatar-modal-close { position: absolute; top: 12px; right: 16px; background: none; border: none; color: #666; font-size: 22px; cursor: pointer; }
        .avatar-modal-close:hover { color: white; }
    </style>
</head>
<body>

<!-- HEADER -->
<div class="header">
    <div class="header-left">
        <img src="image/logo.png" alt="SpikeX" class="header-logo-img">
        <h2 class="header-title">SpikeX Shop</h2>
    </div>
    <div class="header-buttons">
        <a href="index.php"><button>← Catálogo</button></a>
        <a href="logout.php"><button class="btn-logout">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
            Sair
        </button></a>
    </div>
</div>

<div class="profile-page">
    <h1>O Meu Perfil</h1>

    <?php if ($msg): ?>
        <div class="profile-msg profile-msg--<?= $msgType ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="profile-grid">
        <!-- Avatar -->
        <div class="avatar-card">
            <div class="avatar-wrapper">
                <img class="avatar-img" id="avatarPreview"
                     src="<?= $avatarPath ? htmlspecialchars($avatarPath) : 'image/default_avatar.png' ?>"
                     alt="Avatar"
                     onerror="this.src='image/default_avatar.png'">
                <div class="avatar-edit-btn" onclick="document.getElementById('avatarModal').classList.add('active')" title="Alterar foto">✏️</div>
            </div>
            <p class="avatar-name"><?= htmlspecialchars($username) ?></p>
            <p class="avatar-email"><?= htmlspecialchars($email) ?></p>

            <?php if ($isAdmin): ?>
                <!-- Badge SpikeX com duas linhas: CEO + Produtor -->
                <div style="display:flex;flex-direction:column;align-items:center;gap:6px;">
                    <span class="avatar-badge avatar-badge--admin">👑 CEO &amp; Fundador</span>
                    <span class="avatar-badge avatar-badge--admin">🎛️ Produtor Oficial</span>
                </div>
            <?php else: ?>
                <span class="avatar-badge avatar-badge--user">🎧 Utilizador</span>
            <?php endif; ?>
        </div>

        <!-- Editar nome -->
        <div class="edit-card">
            <h3>Editar Perfil</h3>
            <form method="POST">
                <input type="hidden" name="action" value="update_name">
                <div class="field">
                    <label>Nome de Utilizador</label>
                    <input type="text" name="username" value="<?= htmlspecialchars($username) ?>" placeholder="o_teu_nome" required>
                </div>
                <button type="submit" class="submit-btn">💾 Guardar Alterações</button>
            </form>
        </div>
    </div>

    <!-- Beats publicados — apenas admin/SpikeX vê esta secção -->
    <?php if ($isAdmin):
        $myBeats = [];
        $resB = $conn->query("
            SELECT id, title, price, bpm, image_path, uploaded_at, download_cnt
            FROM beats
            WHERE uploaded_by = $uid
            ORDER BY id DESC
        ");
        if ($resB) {
            while ($row = $resB->fetch_assoc()) {
                $myBeats[] = $row;
            }
        }
    ?>
    <div class="mybeats-section">
        <h2>Beats Publicados (<?= count($myBeats) ?>)</h2>
        <?php if (empty($myBeats)): ?>
            <div class="no-purchases"><p>Ainda não publicaste nenhum beat.</p></div>
        <?php else: ?>
            <div class="mybeats-grid">
                <?php foreach ($myBeats as $b):
                    $img  = !empty($b['image_path']) ? htmlspecialchars($b['image_path']) : 'image/default1.jpg';
                    $date = $b['uploaded_at'] ? date('d/m/Y', strtotime($b['uploaded_at'])) : '—';
                ?>
                <div class="mybeat-card">
                    <img src="<?= $img ?>" alt="<?= htmlspecialchars($b['title']) ?>" onerror="this.src='image/default1.jpg'">
                    <div class="mybeat-card-body">
                        <p class="mybeat-card-title"><?= htmlspecialchars($b['title']) ?></p>
                        <p class="mybeat-card-meta"><?= $date ?><?= $b['bpm'] ? ' · ' . $b['bpm'] . ' BPM' : '' ?></p>
                        <p class="mybeat-card-price">€<?= number_format((float)$b['price'], 2, '.', '') ?></p>
                        <p class="mybeat-card-downloads">⬇️ <?= intval($b['download_cnt']) ?> downloads</p>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- Compras -->
    <div class="purchases-section">
        <h2>As Minhas Compras (<?= count($purchases) ?>)</h2>
        <?php if (empty($purchases)): ?>
            <div class="no-purchases">
                <p>🎵 Ainda não fizeste nenhuma compra.</p>
                <a href="index.php" style="color:#007bff;text-decoration:none;font-size:13px;">Explorar catálogo →</a>
            </div>
        <?php else: ?>
            <div class="purchases-grid">
                <?php foreach ($purchases as $p):
                    $img     = !empty($p['image_path']) ? htmlspecialchars($p['image_path']) : 'image/default1.jpg';
                    $date    = date('d/m/Y', strtotime($p['created_at'] ?? 'now'));
                    $license = $p['license_type'] ?? 'basic';
                    $licenseLabels = ['basic'=>'Basic MP3','premium'=>'Premium WAV','unlimited'=>'Ilimitada'];
                    $licenseLabel  = $licenseLabels[$license] ?? 'Basic MP3';
                ?>
                <div class="purchase-card">
                    <img src="<?= $img ?>" alt="<?= htmlspecialchars($p['title']) ?>" onerror="this.src='image/default1.jpg'">
                    <div class="purchase-card-body">
                        <p class="purchase-card-title"><?= htmlspecialchars($p['title']) ?></p>
                        <p class="purchase-card-meta">Comprado em <?= $date ?><?= $p['bpm'] ? ' · ' . $p['bpm'] . ' BPM' : '' ?></p>
                        <span class="purchase-card-license license-<?= $license ?>"><?= $licenseLabel ?></span>
                        <p class="purchase-card-price">€<?= number_format((float)$p['price_paid'], 2, '.', '') ?></p>
                        <div class="download-btns">
                            <a href="download.php?beat=<?= $p['beat_id'] ?>&type=mp3" class="download-btn-sm">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                Download MP3
                            </a>
                            <?php if ($license === 'premium' || $license === 'unlimited'): ?>
                            <a href="download.php?beat=<?= $p['beat_id'] ?>&type=wav" class="download-btn-sm download-btn-sm--wav">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                Download WAV
                            </a>
                            <?php endif; ?>
                            <?php if ($license === 'unlimited'): ?>
                            <a href="download.php?beat=<?= $p['beat_id'] ?>&type=stems" class="download-btn-sm download-btn-sm--stems">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                Download Stems (ZIP)
                            </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- AVATAR MODAL -->
<div id="avatarModal">
    <div class="avatar-modal-box">
        <button class="avatar-modal-close" onclick="document.getElementById('avatarModal').classList.remove('active')">×</button>
        <h3>Alterar Foto</h3>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="action" value="update_avatar">
            <div class="avatar-drop" id="avatarDrop" onclick="document.getElementById('avatarFile').click()">
                <span class="avatar-drop-icon">📷</span>
                <span id="avatarDropLabel">Clica ou arrasta a imagem aqui</span>
                <small style="color:#444">JPG, PNG, WEBP, GIF — máx. 5 MB</small>
            </div>
            <input type="file" id="avatarFile" name="avatar" accept=".jpg,.jpeg,.png,.webp,.gif" style="display:none" onchange="handleAvatarPreview(this)">
            <button type="submit" class="modal-submit" style="width:100%;padding:11px;background:#007bff;color:#fff;border:none;border-radius:7px;font-family:'Barlow',sans-serif;font-size:14px;font-weight:700;cursor:pointer;">
                ✅ Guardar Foto
            </button>
        </form>
    </div>
</div>

<script>
function handleAvatarPreview(input) {
    if (!input.files.length) return;
    const file = input.files[0];
    document.getElementById('avatarDropLabel').textContent = '🖼️ ' + file.name;
    document.getElementById('avatarDrop').classList.add('has-file');
    const reader = new FileReader();
    reader.onload = e => { document.getElementById('avatarPreview').src = e.target.result; };
    reader.readAsDataURL(file);
}
document.getElementById('avatarModal').addEventListener('click', function(e) {
    if (e.target === this) this.classList.remove('active');
});

/* Drag & drop no avatar */
const avatarDrop = document.getElementById('avatarDrop');
avatarDrop.addEventListener('dragover', e => { e.preventDefault(); avatarDrop.style.borderColor = '#007bff'; });
avatarDrop.addEventListener('dragleave', () => { avatarDrop.style.borderColor = ''; });
avatarDrop.addEventListener('drop', e => {
    e.preventDefault();
    avatarDrop.style.borderColor = '';
    const file = e.dataTransfer.files[0];
    if (!file) return;
    const dt = new DataTransfer();
    dt.items.add(file);
    document.getElementById('avatarFile').files = dt.files;
    handleAvatarPreview(document.getElementById('avatarFile'));
});
</script>
</body>
</html>