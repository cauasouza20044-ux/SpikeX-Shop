<?php
session_start();
require 'db.php';

if (empty($_SESSION['uid'])) {
    header('Location: login.php');
    exit;
}

$uid = $_SESSION['uid'];

$rawItems = $_GET['items'] ?? '';
$rawBeats = $_GET['beats'] ?? '';

$itemsList = [];

if ($rawItems !== '') {
    foreach (explode(',', urldecode($rawItems)) as $entry) {
        $parts   = explode('|', $entry);
        $beatId  = intval($parts[0] ?? 0);
        $license = $parts[1] ?? 'basic';
        if (!in_array($license, ['basic','premium','unlimited'])) $license = 'basic';
        if ($beatId > 0) $itemsList[] = ['beatId' => $beatId, 'license' => $license];
    }
} elseif ($rawBeats !== '') {
    foreach (array_filter(array_map('intval', explode(',', $rawBeats))) as $beatId) {
        $itemsList[] = ['beatId' => $beatId, 'license' => 'basic'];
    }
}

if (empty($itemsList)) {
    die('Nenhum beat selecionado. <a href="index.php">Voltar ao catálogo</a>');
}

$beatIds      = array_unique(array_column($itemsList, 'beatId'));
$placeholders = implode(',', array_fill(0, count($beatIds), '?'));
$types        = str_repeat('i', count($beatIds));
$stmt         = $conn->prepare("SELECT id, title, price, file_path FROM beats WHERE id IN ($placeholders)");
$stmt->bind_param($types, ...$beatIds);
$stmt->execute();
$result   = $stmt->get_result();
$beatsMap = [];
while ($row = $result->fetch_assoc()) {
    $beatsMap[$row['id']] = $row;
}
$stmt->close();

$orderItems = [];
foreach ($itemsList as $item) {
    $beat = $beatsMap[$item['beatId']] ?? null;
    if (!$beat) continue;
    $price = (float)$beat['price'];
    if ($item['license'] === 'premium')   $price = 60.00;
    if ($item['license'] === 'unlimited') $price = 130.00;
    $orderItems[] = [
        'beatId'  => $item['beatId'],
        'title'   => $beat['title'],
        'license' => $item['license'],
        'price'   => $price,
    ];
}

if (empty($orderItems)) {
    die('Beats não encontrados. <a href="index.php">Voltar ao catálogo</a>');
}

$totalPrice = array_sum(array_column($orderItems, 'price'));

$success = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($orderItems as $item) {
        $chk = $conn->prepare('SELECT id, license_type FROM purchases WHERE user_id = ? AND beat_id = ?');
        $chk->bind_param('ii', $uid, $item['beatId']);
        $chk->execute();
        $chk->store_result();
        $chk->bind_result($existingId, $existingLicense);
        $alreadyExists = $chk->fetch();
        $chk->close();

        if ($alreadyExists) {
            $order = ['basic'=>0,'premium'=>1,'unlimited'=>2];
            if (($order[$item['license']] ?? 0) > ($order[$existingLicense] ?? 0)) {
                $upd = $conn->prepare('UPDATE purchases SET license_type = ?, price_paid = ? WHERE id = ?');
                $upd->bind_param('sdi', $item['license'], $item['price'], $existingId);
                $upd->execute();
                $upd->close();
            }
        } else {
            $ins = $conn->prepare('INSERT INTO purchases (user_id, beat_id, price_paid, license_type) VALUES (?, ?, ?, ?)');
            $ins->bind_param('iids', $uid, $item['beatId'], $item['price'], $item['license']);
            $ins->execute();
            $ins->close();
        }
    }
    $success = true;
}

$purchasedBeatIds = array_column($orderItems, 'beatId');
?>
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Checkout – SpikeX</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<div class="header">
    <div class="header-left">
        <img src="image/logo.png" alt="SpikeX" class="header-logo-img">
        <h2 class="header-title">SpikeX Shop</h2>
    </div>
    <div class="header-buttons">
        <a href="index.php"><button>← Voltar</button></a>
    </div>
</div>

<div class="checkout-page">
    <div class="checkout-card">
        <h2>Checkout</h2>

        <div class="checkout-beats">
            <?php
            $licenseLabels = ['basic'=>'Basic MP3','premium'=>'Premium WAV','unlimited'=>'Ilimitada'];
            foreach ($orderItems as $item):
                $label = $licenseLabels[$item['license']] ?? 'Basic';
            ?>
            <div class="checkout-beat-row">
                <span><?= htmlspecialchars($item['title']) ?> <small style="color:#555">— <?= $label ?></small></span>
                <span class="checkout-beat-price">€<?= number_format($item['price'], 2, '.', '') ?></span>
            </div>
            <?php endforeach; ?>
            <div class="checkout-total-row">
                <span>Total</span>
                <span>€<?= number_format($totalPrice, 2, '.', '') ?></span>
            </div>
        </div>

        <?php if (!$success): ?>
        <form method="POST" id="paymentForm">
            <p class="checkout-section-title">Dados de Pagamento</p>
            <div class="field">
                <label>Nome Completo</label>
                <input type="text" name="nome" placeholder="João Silva" required>
            </div>
            <div class="field">
                <label>Telemóvel</label>
                <input type="tel" name="telemovel" placeholder="+351 912 345 678" required>
            </div>
            <div class="field">
                <label>Número do Cartão</label>
                <input type="text" name="cartao" placeholder="1234 5678 9012 3456"
                       maxlength="19" oninput="formatCard(this)" required>
            </div>
            <div class="checkout-row-2">
                <div class="field">
                    <label>Validade</label>
                    <input type="text" name="validade" placeholder="MM/AA" maxlength="5"
                           oninput="formatExpiry(this)" required>
                </div>
                <div class="field">
                    <label>CVV</label>
                    <input type="text" name="cvv" placeholder="123" maxlength="3"
                           oninput="this.value=this.value.replace(/\D/g,'')" required>
                </div>
            </div>
            <button type="submit" class="modal-submit" style="margin-top:20px;">
                🔒 Confirmar Pagamento — €<?= number_format($totalPrice, 2, '.', '') ?>
            </button>
        </form>
        <?php endif; ?>
    </div>
</div>

<?php if ($success): ?>
<div class="success-overlay" id="successOverlay">
    <div class="success-modal">
        <div class="success-icon">✅</div>
        <h2>Pagamento Realizado!</h2>
        <p>A tua compra foi confirmada com sucesso.<br>Faz o download dos teus beats abaixo.</p>

        <div class="download-list">
            <?php foreach ($orderItems as $item):
                $license = $item['license'];
            ?>
            <div style="display:flex;flex-direction:column;gap:6px;margin-bottom:14px;">
                <p style="color:#aaa;font-size:12px;margin:0 0 4px;text-align:left;font-weight:600;">🎵 <?= htmlspecialchars($item['title']) ?></p>
                <a href="download.php?beat=<?= $item['beatId'] ?>&type=mp3" class="download-btn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download MP3
                </a>
                <?php if ($license === 'premium' || $license === 'unlimited'): ?>
                <a href="download.php?beat=<?= $item['beatId'] ?>&type=wav" class="download-btn" style="background:#0056b3;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download WAV
                </a>
                <?php endif; ?>
                <?php if ($license === 'unlimited'): ?>
                <a href="download.php?beat=<?= $item['beatId'] ?>&type=stems" class="download-btn" style="background:#6f42c1;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                    Download Stems (ZIP)
                </a>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>

        <a href="index.php" class="success-back">← Voltar ao catálogo</a>
    </div>
</div>

<script>
// Limpar os beats comprados do carrinho no localStorage
(function() {
    const purchasedIds = <?= json_encode(array_map('strval', $purchasedBeatIds)) ?>;
    try {
        let cart = JSON.parse(localStorage.getItem('spikex_cart') || '[]');
        cart = cart.filter(function(item) {
            // O id do item no carrinho pode ser "beatId_licenseType", extrair só o beatId
            const rawId = String(item.beatId || '');
            return !purchasedIds.includes(rawId);
        });
        localStorage.setItem('spikex_cart', JSON.stringify(cart));
    } catch(e) {}
})();
</script>
<?php endif; ?>

<script>
function formatCard(input) {
    let v = input.value.replace(/\D/g, '').substring(0, 16);
    input.value = v.replace(/(.{4})/g, '$1 ').trim();
}
function formatExpiry(input) {
    let v = input.value.replace(/\D/g, '').substring(0, 4);
    if (v.length >= 3) v = v.substring(0,2) + '/' + v.substring(2);
    input.value = v;
}
</script>
</body>
</html>