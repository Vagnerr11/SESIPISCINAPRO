<?php
$conn = mysqli_connect("localhost", "root", "", "db_sesiaqua_oficial");
$msg = "";

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tecnico_id = (int)$_POST['tecnico'];
    $pin_atual = $_POST['pin_atual'];
    $novo_pin = $_POST['novo_pin'];

    // Verifica se o PIN atual está correto
    $stmt = $conn->prepare("SELECT senha FROM tecnicos WHERE id = ?");
    $stmt->bind_param("i", $tecnico_id);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();

    if ($res && $pin_atual === $res['senha']) {
        // Atualiza para o novo PIN
        $upd = $conn->prepare("UPDATE tecnicos SET senha = ? WHERE id = ?");
        $upd->bind_param("si", $novo_pin, $tecnico_id);
        if ($upd->execute()) {
            $msg = "<div class='alert alert-success'>✅ PIN alterado com sucesso!</div>";
        }
    } else {
        $msg = "<div class='alert alert-danger'>❌ PIN atual incorreto!</div>";
    }
}
$tecnicos = mysqli_query($conn, "SELECT * FROM tecnicos ORDER BY nome ASC");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>Alterar PIN - SESIPISCINAPRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <div class="container mt-5" style="max-width: 400px;">
        <div class="card shadow">
            <div class="card-header bg-primary text-white text-center fw-bold">ALTERAR PIN DE ACESSO</div>
            <div class="card-body">
                <?= $msg ?>
                <form method="POST">
                    <label class="fw-bold">Selecione seu Nome</label>
                    <select name="tecnico" class="form-select mb-3" required>
                        <?php while($t = mysqli_fetch_assoc($tecnicos)): ?>
                            <option value="<?=$t['id']?>"><?=$t['nome']?></option>
                        <?php endwhile; ?>
                    </select>
                    
                    <label class="fw-bold">PIN Atual</label>
                    <input type="password" name="pin_atual" class="form-control mb-3" required>
                    
                    <label class="fw-bold text-primary">Novo PIN (Numérico)</label>
                    <input type="password" name="novo_pin" class="form-control mb-3" maxlength="6" inputmode="numeric" required>
                    
                    <button type="submit" class="btn btn-primary w-100 fw-bold">ATUALIZAR PIN</button>
                    <a href="index.php" class="btn btn-link w-100 mt-2 text-decoration-none">Voltar ao Sistema</a>
                </form>
            </div>
        </div>
    </div>
</body>
</html>