<?php
/**
 * SesiAquaControl - Sistema de Gerenciamento de Aferições
 * 
 * Improvements applied:
 * - SQL Injection prevention with prepared statements
 * - Input validation and sanitization
 * - Error handling with exceptions
 * - Code organization with functions
 * - Security enhancements
 */

declare(strict_types=1);

// Configuration - Consider moving to separate config file in production
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'db_sesiaqua_oficial');

/**
 * Establish database connection with error handling
 */
function getDbConnection(): mysqli {
    $conn = @new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conn->connect_error) {
        error_log("Database connection failed: " . $conn->connect_error);
        throw new RuntimeException('Erro de conexão com o banco de dados');
    }
    
    $conn->set_charset('utf8mb4');
    return $conn;
}

/**
 * Sanitize and validate numeric input
 */
function sanitizeNumeric(mixed $value, string $fieldName, float $min = PHP_FLOAT_MIN, float $max = PHP_FLOAT_MAX): float {
    if (!is_numeric($value)) {
        throw new InvalidArgumentException("{$fieldName} deve ser um número válido");
    }
    
    $num = (float)$value;
    if ($num < $min || $num > $max) {
        throw new InvalidArgumentException("{$fieldName} deve estar entre {$min} e {$max}");
    }
    
    return $num;
}

/**
 * Sanitize string input
 */
function sanitizeString(mixed $value, int $maxLength = 255): string {
    $value = trim($value ?? '');
    
    if (empty($value)) {
        return '';
    }
    
    return htmlspecialchars(substr($value, 0, $maxLength), ENT_QUOTES, 'UTF-8');
}

/**
 * Validate pH range (0-14 is valid for water)
 */
function validatePh(float $ph): bool {
    return $ph >= 0 && $ph <= 14;
}

/**
 * Process and save afericao record with prepared statements
 */
function saveAfericao(mysqli $conn, array $data): array {
    // Validate required fields
    $required = ['tecnico_id', 'piscina', 'ph', 'cloro'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            throw new InvalidArgumentException("Campo {$field} é obrigatório");
        }
    }
    
    // Validate pH
    if (!validatePh((float)$data['ph'])) {
        throw new InvalidArgumentException('pH deve estar entre 0 e 14');
    }
    
    // Prepare INSERT statement
    $stmt = $conn->prepare(
        "INSERT INTO afericoes 
        (tecnico_id, piscina, ph, cloro, temp_ambiente, temp_agua, 
         alcalinidade, dureza_agua, acido_cianurico, correcao_aplicada, data_registro) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    
    if (!$stmt) {
        throw new RuntimeException('Erro ao preparar statement: ' . $conn->error);
    }
    
    $stmt->bind_param(
        'isdiiiiidss',
        $data['tecnico_id'],
        $data['piscina'],
        $data['ph'],
        $data['cloro'],
        $data['t_amb'],
        $data['t_agua'],
        $data['alc'],
        $data['dur'],
        $data['aci'],
        $data['obs'],
        $data['data_registro']
    );
    
    if (!$stmt->execute()) {
        throw new RuntimeException('Erro ao salvar aferição: ' . $stmt->error);
    }
    
    $insertId = $stmt->insert_id;
    $stmt->close();
    
    // Update product stock if applicable
    if (!empty($data['prod_id']) && $data['qtd'] > 0) {
        $updateStmt = $conn->prepare(
            "UPDATE produtos SET quantidade_estoque = quantidade_estoque - ? WHERE id = ?"
        );
        
        if ($updateStmt) {
            $updateStmt->bind_param('di', $data['qtd'], $data['prod_id']);
            $updateStmt->execute();
            $updateStmt->close();
        }
    }
    
    return ['success' => true, 'id' => $insertId];
}

/**
 * Fetch technicians for dropdown
 */
function getTecnicos(mysqli $conn): mysqli_result {
    $result = $conn->query("SELECT id, nome FROM tecnicos ORDER BY nome ASC");
    if (!$result) {
        throw new RuntimeException('Erro ao buscar técnicos: ' . $conn->error);
    }
    return $result;
}

/**
 * Fetch products for dropdown
 */
function getProdutos(mysqli $conn): mysqli_result {
    $result = $conn->query("SELECT id, nome_produto, quantidade_estoque FROM produtos ORDER BY nome_produto ASC");
    if (!$result) {
        throw new RuntimeException('Erro ao buscar produtos: ' . $conn->error);
    }
    return $result;
}

/**
 * Fetch afericao history
 */
function getHistorico(mysqli $conn): mysqli_result {
    $result = $conn->query(
        "SELECT a.*, t.nome as nome_tecnico 
         FROM afericoes a 
         JOIN tecnicos t ON a.tecnico_id = t.id 
         ORDER BY a.data_registro DESC"
    );
    if (!$result) {
        throw new RuntimeException('Erro ao buscar histórico: ' . $conn->error);
    }
    return $result;
}

/**
 * Authenticate technician by PIN
 */
function authenticateTecnico(mysqli $conn, int $tecnicoId, string $pin): ?array {
    $stmt = $conn->prepare("SELECT id, nome, senha FROM tecnicos WHERE id = ?");
    
    if (!$stmt) {
        return null;
    }
    
    $stmt->bind_param('i', $tecnicoId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $user = $result->fetch_assoc();
    $stmt->close();
    
    if ($user && $user['senha'] === $pin) {
        unset($user['senha']); // Don't expose password in response
        return $user;
    }
    
    return null;
}

// Main execution
$msg = '';
$msgType = 'info'; // info, success, danger, warning

try {
    $conn = getDbConnection();
    
    // Fetch data for page load
    $tecnicos = getTecnicos($conn);
    $produtos = getProdutos($conn);
    $historico = getHistorico($conn);
    
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['btn_salvar'])) {
        // Sanitize and validate inputs
        $tecnico_id = (int)($_POST['tecnico'] ?? 0);
        $pin = sanitizeString($_POST['senha_pin'] ?? '', 10);
        
        if ($tecnico_id <= 0) {
            throw new InvalidArgumentException('Técnico inválido');
        }
        
        // Authenticate
        $user = authenticateTecnico($conn, $tecnico_id, $pin);
        
        if (!$user) {
            $msg = '❌ Senha incorreta!';
            $msgType = 'danger';
        } else {
            // Prepare data array
            $afericaoData = [
                'tecnico_id' => $tecnico_id,
                'piscina' => sanitizeString($_POST['piscina'] ?? '', 50),
                'ph' => sanitizeNumeric($_POST['ph'] ?? 0, 'pH', 0, 14),
                'cloro' => sanitizeNumeric($_POST['cloro'] ?? 0, 'Cloro', 0, 20),
                't_amb' => sanitizeNumeric($_POST['t_amb'] ?? 0, 'Temperatura Ambiente', -10, 60),
                't_agua' => sanitizeNumeric($_POST['t_agua'] ?? 0, 'Temperatura Água', 0, 50),
                'alc' => sanitizeNumeric($_POST['alc'] ?? 0, 'Alcalinidade', 0, 300),
                'dur' => sanitizeNumeric($_POST['dur'] ?? 0, 'Dureza', 0, 500),
                'aci' => sanitizeNumeric($_POST['aci'] ?? 0, 'Ácido Cianúrico', 0, 300),
                'prod_id' => !empty($_POST['prod_id']) ? (int)$_POST['prod_id'] : null,
                'qtd' => sanitizeNumeric($_POST['qtd'] ?? 0, 'Quantidade', 0, 1000),
                'data_registro' => date('Y-m-d H:i:s'),
                'obs' => ''
            ];
            
            // Build observation based on product usage
            if (!empty($afericaoData['prod_id'])) {
                // Fetch product name using prepared statement
                $prodStmt = $conn->prepare("SELECT nome_produto FROM produtos WHERE id = ?");
                if ($prodStmt) {
                    $prodStmt->bind_param('i', $afericaoData['prod_id']);
                    $prodStmt->execute();
                    $prodResult = $prodStmt->get_result();
                    $produto = $prodResult->fetch_assoc();
                    $prodStmt->close();
                    
                    if ($produto) {
                        $afericaoData['obs'] = sprintf(
                            "Aplicado: %.2f de %s", 
                            $afericaoData['qtd'], 
                            $produto['nome_produto']
                        );
                    }
                }
            }
            
            if (empty($afericaoData['obs'])) {
                $afericaoData['obs'] = 'Coleta realizada.';
            }
            
            // Save afericao
            $result = saveAfericao($conn, $afericaoData);
            
            $msg = sprintf('✅ Registro de %s salvo com sucesso!', $user['nome']);
            $msgType = 'success';
            
            // Refresh data after save
            $tecnicos = getTecnicos($conn);
            $produtos = getProdutos($conn);
            $historico = getHistorico($conn);
        }
    }
    
} catch (InvalidArgumentException $e) {
    $msg = '❌ ' . $e->getMessage();
    $msgType = 'danger';
    error_log("Validation error: " . $e->getMessage());
} catch (RuntimeException $e) {
    $msg = '❌ Erro no sistema. Por favor, tente novamente mais tarde.';
    $msgType = 'danger';
    error_log("System error: " . $e->getMessage());
} catch (Throwable $e) {
    $msg = '❌ Erro inesperado. Contate o administrator.';
    $msgType = 'danger';
    error_log("Unexpected error: " . $e->getMessage());
}

// Helper function to render alert messages
function renderAlert(string $message, string $type = 'info'): string {
    $typeClass = match($type) {
        'success' => 'alert-success',
        'danger' => 'alert-danger',
        'warning' => 'alert-warning',
        default => 'alert-info'
    };
    
    return sprintf(
        '<div class="alert %s shadow-sm" role="alert">%s</div>',
        $typeClass,
        $message
    );
}

$tecnicos = mysqli_query($conn, "SELECT * FROM tecnicos ORDER BY nome ASC");
$produtos = mysqli_query($conn, "SELECT * FROM produtos ORDER BY nome_produto ASC");
$historico = mysqli_query($conn, "SELECT a.*, t.nome as nome_tecnico FROM afericoes a JOIN tecnicos t ON a.tecnico_id = t.id ORDER BY a.data_registro DESC");
?>

<!DOCTYPE html>
<html lang="pt-br">
<head>
    <meta charset="UTF-8"><title>SesiAquaControl PRO</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f4f6f9; font-size: 0.85rem; }
        .cabecalho-sesi { background: #e30613; color: white; padding: 25px; text-align: center; border-bottom: 5px solid #004a99; }
        .card-header { background: #004a99 !important; color: white; font-weight: bold; }
        input::-webkit-outer-spin-button, input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
        @media print { .no-print { display: none; } .container-fluid { width: 100%; } }
    </style>
</head>
<body>

<div class="cabecalho-sesi shadow no-print">
    <h2 class="mb-0">SERVIÇO SOCIAL DA INDÚSTRIA - SESI ARARAS</h2>
    <p class="mb-0 fw-bold text-uppercase">Relatório Oficial de Balneabilidade e Tratamento de Piscinas</p>
</div>

<div class="container-fluid py-3">
    <div class="d-flex justify-content-end mb-3 no-print">
        <a href="https://wa.me/5519999999999?text=Relatorio_SESI_Araras_Pronto" target="_blank" class="btn btn-success me-2 fw-bold">📲 WhatsApp</a>
        <button onclick="window.print()" class="btn btn-dark fw-bold">📑 Imprimir Relatório</button>
    </div>

    <?php if (!empty($msg)): ?>
        <?php echo renderAlert($msg, $msgType); ?>
    <?php endif; ?>

    <div class="row no-print mb-4">
        <div class="col-12">
            <div class="card shadow-sm">
                <div class="card-header">Formulário de Aferição</div>
                <div class="card-body">
                    <form method="POST" action="index.php">
                        <div class="row g-3">
                            <div class="col-md-3"><label class="fw-bold">Técnico</label>
                                <select name="tecnico" class="form-select border-primary"><?php while($t = mysqli_fetch_assoc($tecnicos)){ echo "<option value='".$t['id']."'>".$t['nome']."</option>"; } ?></select>
                            </div>
                            <div class="col-md-2"><label class="fw-bold text-danger">Senha PIN</label>
                                <input type="password" name="senha_pin" class="form-control border-danger" required>
                            </div>
                            <div class="col-md-3"><label class="fw-bold">Piscina</label>
                                <select name="piscina" class="form-select"><option>Infantil</option><option>Recreativa</option><option>Lava-pés</option></select>
                            </div>
                            <div class="col-md-2"><label class="fw-bold">pH</label><input type="number" step="0.1" name="ph" class="form-control" required></div>
                            <div class="col-md-2"><label class="fw-bold">Cloro (ppm)</label><input type="number" step="0.1" name="cloro" class="form-control" required></div>

                            <div class="col-md-3"><label class="fw-bold text-primary">Temp. Ambiente (°C)</label><input type="number" step="0.1" name="t_amb" class="form-control"></div>
                            <div class="col-md-3"><label class="fw-bold text-primary">Temp. Água (°C)</label><input type="number" step="0.1" name="t_agua" class="form-control"></div>
                            
                            <div class="col-md-2"><label class="text-muted small">Alcalinidade</label><input type="number" name="alc" class="form-control"></div>
                            <div class="col-md-2"><label class="text-muted small">Dureza</label><input type="number" name="dur" class="form-control"></div>
                            <div class="col-md-2"><label class="text-muted small">Ác. Cianúrico</label><input type="number" name="aci" class="form-control"></div>

                            <div class="col-md-5 mt-3"><label class="fw-bold">Produto Aplicado</label>
                                <select name="prod_id" class="form-select"><?php mysqli_data_seek($produtos, 0); while($p = mysqli_fetch_assoc($produtos)){ echo "<option value='".$p['id']."'>".$p['nome_produto']." (Saldo: ".$p['quantidade_estoque'].")</option>"; } ?></select>
                            </div>
                            <div class="col-md-2 mt-3"><label class="fw-bold">Quantidade</label><input type="number" step="0.1" name="qtd" class="form-control"></div>
                            <div class="col-md-5 mt-3 pt-4"><button type="submit" name="btn_salvar" class="btn btn-primary w-100 fw-bold py-2">SALVAR E ATUALIZAR RELATÓRIO</button></div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card shadow-sm">
        <div class="card-header bg-secondary">Histórico de Balneabilidade - SESI Araras</div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm text-center align-middle mb-0">
                <thead class="table-dark small">
                    <tr>
                        <th>Data/Hora</th>
                        <th>Técnico</th>
                        <th>Piscina</th>
                        <th>pH/Cloro</th>
                        <th>Temp Amb/Água</th>
                        <th>Alc/Dur/Ác</th>
                        <th>Status</th>
                        <th>Obs / Correção</th>
                    </tr>
                </thead>
                <tbody class="small">
                    <?php while($row = mysqli_fetch_assoc($historico)): 
                        $status = ($row['ph'] >= 7.2 && $row['ph'] <= 7.6) ? "✅ OK" : "⚠️ AJUSTAR";
                    ?>
                    <tr>
                        <td class="fw-bold"><?php echo date('d/m/y H:i', strtotime($row['data_registro'])); ?></td>
                        <td><?php echo $row['nome_tecnico']; ?></td>
                        <td><?php echo $row['piscina']; ?></td>
                        <td class="fw-bold"><?php echo $row['ph']." / ".$row['cloro']; ?></td>
                        <td><?php echo $row['temp_ambiente']."° / ".$row['temp_agua']."°"; ?></td>
                        <td class="text-muted"><?php echo $row['alcalinidade']."/".$row['dureza_agua']."/".$row['acido_cianurico']; ?></td>
                        <td class="fw-bold"><?php echo $status; ?></td>
                        <td class="text-start"><?php echo $row['correcao_aplicada']; ?></td>
                    </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

</body>
</html>