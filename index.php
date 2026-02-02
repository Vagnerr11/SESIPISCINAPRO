<?php
$conn = mysqli_connect("localhost", "root", "", "db_sesiaqua_oficial");
$msg = "";

// 1. LÓGICA DE SALVAR AFERIÇÃO (COM BLOQUEIO DE SEGURANÇA)
if (isset($_POST['btn_salvar'])) {
    $tecnico_id = $_POST['tecnico']; 
    $pin_digitado = $_POST['senha_pin'];

    // BUSCA A SENHA EXATA DO TÉCNICO SELECIONADO
    $sql_busca = "SELECT senha, nome FROM tecnicos WHERE id = '$tecnico_id'";
    $res_busca = mysqli_query($conn, $sql_busca);
    $dados_usuario = mysqli_fetch_assoc($res_busca);

    // COMPARAÇÃO BLINDADA
    if ($pin_digitado !== $dados_usuario['senha']) {
        $msg = "<div class='alert alert-danger shadow-sm'>
                    <h4 class='alert-heading'>❌ ACESSO NEGADO!</h4>
                    <p>A senha digitada não pertence ao técnico <strong>".$dados_usuario['nome']."</strong>. 
                    O registro foi bloqueado por segurança.</p>
                </div>";
    } else {
        // SE CHEGOU AQUI, A SENHA ESTÁ CORRETA
        $piscina = $_POST['piscina']; $turno = $_POST['turno'];
        $ph = $_POST['ph']; $cloro = $_POST['cloro'];
        $t_amb = $_POST['t_amb']; $t_agua = $_POST['t_agua'];
        $alc = !empty($_POST['alcalinidade']) ? $_POST['alcalinidade'] : "0";
        $dur = !empty($_POST['dureza']) ? $_POST['dureza'] : "0";
        $acid = !empty($_POST['acido']) ? $_POST['acido'] : "0";
        $prod_id = $_POST['prod_id']; $qtd = $_POST['qtd'];

        $obs = $turno;
        if(!empty($prod_id)) {
            $res_p = mysqli_query($conn, "SELECT nome_produto FROM produtos WHERE id = $prod_id");
            $p_nome = mysqli_fetch_assoc($res_p);
            $obs .= " | Aplicado: " . $qtd . " de " . $p_nome['nome_produto'];
        }

        $query = "INSERT INTO afericoes (tecnico_id, piscina, ph, cloro, temp_ambiente, temp_agua, alcalinidade, dureza_agua, acido_cianurico, correcao_aplicada) 
                VALUES ($tecnico_id, '$piscina', '$ph', '$cloro', '$t_amb', '$t_agua', '$alc', '$dur', '$acid', '$obs')";
        
        if (mysqli_query($conn, $query)) {
            if (!empty($prod_id)) {
                mysqli_query($conn, "UPDATE produtos SET quantidade_estoque = quantidade_estoque - $qtd WHERE id = $prod_id");
            }
            $msg = "<div class='alert alert-success shadow-sm'>✅ <strong>Autenticado!</strong> Registro realizado com sucesso no nome de ".$dados_usuario['nome'].".</div>";
        }
    }
}

// 2. LÓGICA DE ALTERAR SENHA
if (isset($_POST['btn_alterar_senha'])) {
    $id_tec = $_POST['tecnico_alt'];
    $senha_atual = $_POST['senha_atual'];
    $nova_senha = $_POST['nova_senha'];
    $res = mysqli_query($conn, "SELECT senha FROM tecnicos WHERE id = $id_tec");
    $row = mysqli_fetch_assoc($res);
    if ($row['senha'] === $senha_atual) {
        mysqli_query($conn, "UPDATE tecnicos SET senha = '$nova_senha' WHERE id = $id_tec");
        $msg = "<div class='alert alert-info'>✅ Senha atualizada com sucesso!</div>";
    } else {
        $msg = "<div class='alert alert-warning'>⚠️ Falha ao alterar: Senha atual incorreta.</div>";
    }
}

$tecnicos = mysqli_query($conn, "SELECT * FROM tecnicos ORDER BY nome ASC");
$produtos = mysqli_query($conn, "SELECT * FROM produtos ORDER BY nome_produto ASC");
$historico = mysqli_query($conn, "SELECT a.*, t.nome as nome_tecnico FROM afericoes a JOIN tecnicos t ON a.tecnico_id = t.id ORDER BY a.data_registro DESC LIMIT 8");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><title>SESI AquaControl - Vagner Luiz</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        .nav-sesi { background: #004a99; color: white; padding: 15px; font-weight: bold; }
        .status-ok { background: #198754; color: white; }
        .status-ajustar { background: #dc3545; color: white; }
        .status-corrigindo { background: #ffc107; color: #000; font-weight: bold; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body class="bg-light">

<div class="nav-sesi mb-4 no-print d-flex justify-content-between shadow">
    <span>SESI Araras - Gestão Profissional</span>
    <div>
        <button class="btn btn-sm btn-warning me-2" data-bs-toggle="modal" data-bs-target="#modalSenha">Alterar Senha</button>
        <button onclick="window.print()" class="btn btn-sm btn-light">Relatório PDF</button>
    </div>
</div>

<div class="container mb-5">
    <?= $msg ?>
    
    <div class="row g-3 no-print">
        <div class="col-md-8">
            <div class="card shadow border-0">
                <div class="card-header bg-primary text-white fw-bold">Registro de Balneabilidade</div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row mb-3">
                            <div class="col-md-6"><label class="fw-bold">Selecionar Técnico</label>
                                <select name="tecnico" class="form-select border-primary"><?php mysqli_data_seek($tecnicos, 0); while($t = mysqli_fetch_assoc($tecnicos)){ echo "<option value='".$t['id']."'>".$t['nome']."</option>"; } ?></select>
                            </div>
                            <div class="col-md-3"><label class="fw-bold text-danger">PIN / Senha</label>
                                <input type="password" name="senha_pin" class="form-control border-danger" required>
                            </div>
                            <div class="col-md-3"><label class="fw-bold">Turno</label>
                                <select name="turno" class="form-select"><option>07h</option><option>09h</option><option>11h</option><option>13h</option><option>15h</option><option>17h</option></select>
                            </div>
                        </div>

                        <div class="row mb-3 text-center bg-white p-2 rounded shadow-sm border">
                            <div class="col"><label class="small">pH</label><input type="number" step="0.1" name="ph" class="form-control" required></div>
                            <div class="col"><label class="small">Cloro</label><input type="number" step="0.1" name="cloro" class="form-control" required></div>
                            <div class="col"><label class="small">T. Amb</label><input type="number" step="0.1" name="t_amb" class="form-control" required></div>
                            <div class="col"><label class="small">T. Água</label><input type="number" step="0.1" name="t_agua" class="form-control" required></div>
                            <div class="col-md-3"><label class="small">Piscina</label><select name="piscina" class="form-select form-select-sm"><option>Infantil</option><option>Recreativa</option><option>Lava-pés</option></select></div>
                        </div>

                        <div class="row mb-3 p-3 border rounded bg-white">
                            <label class="fw-bold text-muted mb-2 small italic">Aferição Quinzenal (Alcalinidade / Dureza / Ácido):</label>
                            <div class="col"><input type="number" name="alcalinidade" class="form-control form-control-sm" placeholder="Alc."></div>
                            <div class="col"><input type="number" name="dureza" class="form-control form-control-sm" placeholder="Dur."></div>
                            <div class="col"><input type="number" name="acido" class="form-control form-control-sm" placeholder="Ác."></div>
                        </div>

                        <div class="p-2 border rounded mb-3 bg-white text-success">
                            <label class="small fw-bold">Insumo Utilizado (Baixa Automática):</label>
                            <div class="row g-2">
                                <div class="col-8"><select name="prod_id" class="form-select form-select-sm"><option value="">Selecione o produto...</option><?php mysqli_data_seek($produtos, 0); while($p = mysqli_fetch_assoc($produtos)){ echo "<option value='".$p['id']."'>".$p['nome_produto']." (".$p['quantidade_estoque'].")</option>"; } ?></select></div>
                                <div class="col-4"><input type="number" step="0.1" name="qtd" class="form-control form-control-sm" placeholder="Qtd"></div>
                            </div>
                        </div>

                        <button type="submit" name="btn_salvar" class="btn btn-primary w-100 fw-bold shadow">AUTENTICAR E SALVAR REGISTRO</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card shadow border-0 h-100"><div class="card-header bg-success text-white">Estoque em Tempo Real</div><div class="card-body p-0"><ul class="list-group list-group-flush"><?php mysqli_data_seek($produtos, 0); while($p = mysqli_fetch_assoc($produtos)): ?><li class="list-group-item d-flex justify-content-between small"><?= $p['nome_produto'] ?> <strong><?= $p['quantidade_estoque'] ?></strong></li><?php endwhile; ?></ul></div></div>
        </div>
    </div>

    <div class="card shadow border-0 mt-4">
        <div class="card-header bg-dark text-white text-center">Relatório Bi-horário de Balneabilidade</div>
        <div class="table-responsive"><table class="table table-sm text-center align-middle mb-0 small">
            <thead><tr><th>Data/Hora</th><th>Técnico</th><th>Piscina</th><th>pH/Cloro</th><th>Alc/Dur/Ác</th><th>Status</th><th>Ação</th></tr></thead>
            <tbody><?php while($row = mysqli_fetch_assoc($historico)): $ok = ($row['ph'] >= 7.2 && $row['ph'] <= 7.6 && $row['cloro'] >= 1.0 && $row['cloro'] <= 3.0); $corr = (strpos($row['correcao_aplicada'], 'Aplicado:') !== false); $badge = $ok ? "status-ok" : ($corr ? "status-corrigindo" : "status-ajustar"); $txt = $ok ? "✓ OK" : ($corr ? "🔧 EM CORREÇÃO" : "❌ AJUSTAR"); ?>
                <tr><td><?= date('d/m H:i', strtotime($row['data_registro'])) ?></td><td class="fw-bold"><?= $row['nome_tecnico'] ?></td><td><?= $row['piscina'] ?></td><td><?= $row['ph']." / ".$row['cloro'] ?></td><td><?= $row['alcalinidade']."/".$row['dureza_agua']."/".$row['acido_cianurico'] ?></td><td><span class="badge w-100 <?= $badge ?>"><?= $txt ?></span></td><td class="text-muted small"><?= $row['correcao_aplicada'] ?></td></tr>
            <?php endwhile; ?></tbody>
        </table></div>
    </div>
</div>

<div class="modal fade" id="modalSenha" tabindex="-1"><div class="modal-dialog"><div class="modal-content"><form method="POST"><div class="modal-header"><h5>Mudar PIN de Acesso</h5></div><div class="modal-body"><label>Selecione seu nome:</label><select name="tecnico_alt" class="form-select mb-3"><?php mysqli_data_seek($tecnicos, 0); while($t = mysqli_fetch_assoc($tecnicos)){ echo "<option value='".$t['id']."'>".$t['nome']."</option>"; } ?></select><label>PIN Atual:</label><input type="password" name="senha_atual" class="form-control mb-3" required><label>Novo PIN:</label><input type="password" name="nova_senha" class="form-control mb-3" required></div><div class="modal-footer"><button type="submit" name="btn_alterar_senha" class="btn btn-primary">Atualizar Senha</button></div></form></div></div></div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>