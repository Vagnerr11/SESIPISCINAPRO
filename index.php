<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
/**
 * SESIPISCINAPRO - Versão de Entrega Final 
 * FATEC Araras / Claretiano - Aluno: Vagner
 */

$conn = mysqli_connect("localhost", "root", "", "db_sesiaqua_oficial");
if (!$conn) { die("Erro de conexão: " . mysqli_connect_error()); }

$msg = ""; $msgType = "info";

// --- LÓGICA DE PROCESSAMENTO ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_salvar'])) {
    $tecnico_id = (int)$_POST['tecnico'];
    $pin_digitado = trim((string)$_POST['senha_pin']);

    $stmt = $conn->prepare("SELECT senha, nome FROM tecnicos WHERE id = ?");
    $stmt->bind_param("i", $tecnico_id);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if (!$user || $pin_digitado !== trim((string)$user['senha'])) {
        $msg = "❌ PIN incorreto!"; $msgType = "danger";
    } else {
        $data_agora = date('Y-m-d H:i:s');
        $piscina = $_POST['piscina'];
        $ph = $_POST['ph'];
        $cloro = $_POST['cloro'];
        $t_amb = $_POST['temp_ambiente'] ?: 0;
        $t_pisc = $_POST['temp_piscina'] ?: 0;
        $alc = $_POST['alc'] ?: 0;
        $dur = $_POST['dur'] ?: 0;
        $aci = $_POST['aci'] ?: 0;
        
        $prod_id = !empty($_POST['prod_id']) ? $_POST['prod_id'] : null;
        $qtd = $_POST['qtd'] ?: 0;
        $obs = "Coleta padrão.";

        if ($prod_id && $qtd > 0) {
            $p_res = mysqli_query($conn, "SELECT nome_produto FROM produtos WHERE id = '$prod_id'");
            $p_row = mysqli_fetch_assoc($p_res);
            $obs = "Aplicado $qtd de " . $p_row['nome_produto'];
            mysqli_query($conn, "UPDATE produtos SET quantidade_estoque = quantidade_estoque - $qtd WHERE id = '$prod_id'");
        }

       // Verifique se o INSERT tem exatamente esses nomes
$sql = "INSERT INTO afericoes (tecnico_id, piscina, ph, cloro, alcalinidade, dureza_agua, acido_cianurico, temp_ambiente, temp_piscina, data_registro, correcao_aplicada) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

$stmt_ins = $conn->prepare($sql);
// "issddddddss" -> i(inteiro), s(string), d(decimal)
$stmt_ins->bind_param("issddddddss", $tecnico_id, $piscina, $ph, $cloro, $alc, $dur, $aci, $t_amb, $t_pisc, $data_agora, $obs);
        if ($stmt_ins->execute()) {
            $msg = "✅ Registro realizado com sucesso!"; $msgType = "success";
        }
    }
}

$tecnicos = mysqli_query($conn, "SELECT * FROM tecnicos ORDER BY nome ASC");
$produtos = mysqli_query($conn, "SELECT * FROM produtos ORDER BY nome_produto ASC");
$historico = mysqli_query($conn, "SELECT a.*, t.nome as nome_tecnico FROM afericoes a JOIN tecnicos t ON a.tecnico_id = t.id ORDER BY a.data_registro DESC LIMIT 8");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8">
    <title>SesiAquaControl - Sistema Profissional</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f0f2f5; font-size: 0.85rem; }
        .cabecalho { background: #e30613; color: white; padding: 15px; text-align: center; border-bottom: 5px solid #004a99; }
        .card-header { background: #004a99; color: white; font-weight: bold; }
        .secao-oculta { display: none; background: #fff; padding: 20px; border: 1px solid #ddd; border-radius: 8px; margin-top: 10px; }
        @media print { .no-print { display: none; } }
    </style>
</head>
<body>

<div class="cabecalho shadow no-print mb-4">
    <h3 class="mb-0">SESI ARARAS - GESTÃO DE BALNEABILIDADE</h3>
    <small>CONTROLE DE QUALIDADE E ESTOQUE DE INSUMOS</small>
</div>
<div class="container-fluid py-3">
   <div class="d-flex justify-content-end gap-2 mb-4 mt-2 no-print">
        <a href="https://api.whatsapp.com/send?text=Relatório+Sesi+AquaControl+Atualizado+em+<?=date('d/m/H:i')?>" 
           target="_blank" class="btn btn-success fw-bold shadow-sm">
           📲 Enviar via WhatsApp
        </a>
        <button onclick="window.print()" class="btn btn-dark fw-bold shadow-sm">
           📑 Imprimir Relatório (PDF)
        </button>
    </div>

    <?php if($msg): ?> 
        <div class="alert alert-<?=$msgType?> alert-dismissible fade show shadow-sm border-0">
            <?=$msg?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div> 
    <?php endif; ?>
<div class="mt-2 no-print">
    <a href="alterar_pin.php" class="btn btn-sm btn-outline-light" style="font-size: 0.7rem; border-color: rgba(255,255,255,0.5);">
        🔑 ALTERAR MEU PIN DE ACESSO
    </a>
</div>
<div class="container-fluid">
    <?php if($msg): ?> <div class="alert alert-<?=$msgType?> alert-dismissible fade show"><?=$msg?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div> <?php endif; ?>

    <div class="row">
        <div class="col-lg-8 no-print">
            <div class="card shadow-sm border-0 mb-4">
                <div class="card-header text-center">NOVA AFERIÇÃO BI-HORÁRIA</div>
                <div class="card-body">
                    <form method="POST">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="fw-bold">Técnico Responsável</label>
                                <select name="tecnico" class="form-select" required>
                                    <option value="">Selecione...</option>
                                    <?php while($t = mysqli_fetch_assoc($tecnicos)): ?>
                                        <option value="<?=$t['id']?>"><?=$t['nome']?></option>
                                    <?php endwhile; ?>
                                </select>
                            </div>
                             <div class="col-md-2">
    <label class="fw-bold text-danger">PIN</label>
    <input type="password" name="senha_pin" class="form-control border-danger" 
           inputmode="numeric" pattern="[0-9]*" maxlength="6" placeholder="****" required>
</div>
                            <div class="col-md-3"><label class="fw-bold">Piscina</label><select name="piscina" class="form-select"><option>Infantil</option><option>Recreativa</option><option>Lava-pés</option></select></div>
                            <div class="col-md-3"><label class="fw-bold">Temp. Ambiente (°C)</label><input type="number" step="0.1" name="temp_ambiente" class="form-control"></div>

                            <div class="col-md-3"><label class="fw-bold">pH</label><input type="number" step="0.1" name="ph" class="form-control" required></div>
                            <div class="col-md-3"><label class="fw-bold">Cloro (ppm)</label><input type="number" step="0.1" name="cloro" class="form-control" required></div>
                            <div class="col-md-3"><label class="fw-bold">Temp. Água (°C)</label><input type="number" step="0.1" name="temp_piscina" class="form-control"></div>

                            <div class="col-12 text-center mt-3">
                                <button type="button" class="btn btn-outline-primary btn-sm" onclick="exibir('estoque')">📦 ADICIONAR PRODUTO (CORREÇÃO)</button>
                                <button type="button" class="btn btn-outline-secondary btn-sm" onclick="exibir('quinzenal')">📅 PARÂMETROS QUINZENAIS</button>
                            </div>

                            <div id="box-estoque" class="secao-oculta col-12">
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <label>Produto Utilizado</label>
                                        <select name="prod_id" class="form-select">
                                            <option value="">Nenhum material utilizado</option>
                                            <?php mysqli_data_seek($produtos, 0); while($p = mysqli_fetch_assoc($produtos)): ?>
                                                <option value="<?=$p['id']?>"><?=$p['nome_produto']?> (Estoque: <?=$p['quantidade_estoque']?>)</option>
                                            <?php endwhile; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-4"><label>Qtd Aplicada</label><input type="number" step="0.01" name="qtd" class="form-control" placeholder="0.5"></div>
                                </div>
                            </div>

                            <div id="box-quinzenal" class="secao-oculta col-12">
                                <div class="row g-2">
                                    <div class="col-md-4"><label>Alcalinidade</label><input type="number" name="alc" class="form-control"></div>
                                    <div class="col-md-4"><label>Dureza</label><input type="number" name="dur" class="form-control"></div>
                                    <div class="col-md-4"><label>Cianúrico</label><input type="number" name="aci" class="form-control"></div>
                                </div>
                            </div>

                            <div class="col-12 mt-4"><button type="submit" name="btn_salvar" class="btn btn-danger w-100 fw-bold py-2 shadow">REGISTRAR E ATUALIZAR SISTEMA</button></div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-4 no-print">
            <div class="card shadow-sm border-0">
                <div class="card-header bg-dark text-white text-center">ESTOQUE GERAL DE INSUMOS</div>
                <div class="card-body p-0">
                    <table class="table table-sm table-hover mb-0">
                        <thead class="table-light"><tr><th>Produto</th><th class="text-center">Saldo</th></tr></thead>
                        <tbody>
                            <?php 
                            mysqli_data_seek($produtos, 0); 
                            while($p = mysqli_fetch_assoc($produtos)): 
                                $classeEstoque = "";
                                if ($p['quantidade_estoque'] < 5) {
                                    $classeEstoque = "table-danger";
                                } elseif ($p['quantidade_estoque'] < 10) {
                                    $classeEstoque = "table-warning";
                                }
                            ?>
                                <tr class="<?=$classeEstoque?>">
                                    <td><?=$p['nome_produto']?></td>
                                    <td class="text-center fw-bold">
                                        <?=$p['quantidade_estoque']?>
                                        <?php if($p['quantidade_estoque'] < 5): ?>
                                            <small class="d-block text-danger" style="font-size: 0.65rem;">REPOR!</small>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm border-0">
        <div class="card-header bg-secondary">HISTÓRICO RECENTE</div>
        <div class="table-responsive">
            <table class="table table-sm table-bordered text-center align-middle mb-0">
                <thead class="table-dark small">
                    <tr><th>Data/Hora</th><th>Piscina</th><th>Amb/Água</th><th>pH/Cl</th><th>Alc/Dur/Aci</th><th>Ação / Baixa</th></tr>
                </thead>
                <tbody class="small">
                    <?php while($h = mysqli_fetch_assoc($historico)): ?>
                    <tr>
                        <td><?=date('d/m H:i', strtotime($h['data_registro']))?></td>
                        <td class="fw-bold"><?=$h['piscina']?></td>
                        <td><?=$h['temp_ambiente']?>° / <?=$h['temp_piscina']?>°</td>
                        <td>
                            <span class="<?=($h['ph'] < 7.2 || $h['ph'] > 7.6) ? 'badge bg-danger' : 'badge bg-success'?>"><?=$h['ph']?></span>
                            <span class="badge bg-primary"><?=$h['cloro']?></span>
                        </td>
                        <td class="text-muted small"><?=$h['alcalinidade']?>/<?=$h['dureza_agua']?>/<?=$h['acido_cianurico']?></td>
                        <td class="text-start small"><?=$h['correcao_aplicada']?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function exibir(id) {
    var box = document.getElementById('box-' + id);
    box.style.display = (box.style.display === 'block') ? 'none' : 'block';
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>