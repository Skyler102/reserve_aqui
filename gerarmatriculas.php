<?php
require_once __DIR__ . '/includes/session_sec.php';
require_once __DIR__ . '/includes/db_conexao.php';
require_once __DIR__ . '/includes/bib.php';

// Verificar se o usuário está autenticado
if (!isset($_SESSION['auth_gerador']) || $_SESSION['auth_gerador'] !== true) {
    header("Location: login_gerador.php");
    exit();
}

// --- Lógica de Filtro e Ordenação ---
$filter_tipo = filter_input(INPUT_GET, 'filter_tipo', FILTER_SANITIZE_STRING) ?? 'all';
$filter_tipo = in_array($filter_tipo, ['PROF', 'GEST', 'all']) ? $filter_tipo : 'all';

$sort = filter_input(INPUT_GET, 'sort', FILTER_SANITIZE_STRING) ?? 'date_desc';
$order_by_options = [
    'date_desc' => 'm.id DESC', 
    'date_asc' => 'm.id ASC', 
    'type_asc' => 'm.tipo_usuario ASC, m.id DESC', 
    'status_asc' => 'm.usado ASC, m.id DESC' 
];
$order_by_sql = $order_by_options[$sort] ?? $order_by_options['date_desc'];

// Preparar a cláusula WHERE e os parâmetros para o filtro
$where_sql = "";
$where_params = [];
if ($filter_tipo !== 'all') {
    $where_sql = " WHERE m.tipo_usuario = :filter_tipo";
    
    // 🐞 CORREÇÃO DO BUG DE FILTRAGEM:
    // Converte o valor do filtro (PROF/GEST) para o valor do banco (professor/admin)
    $where_params[':filter_tipo'] = ($filter_tipo === 'PROF') ? 'professor' : 'admin';
}

// Parâmetros de link para manter os filtros na paginação
$link_params = [];
if ($filter_tipo !== 'all') $link_params['filter_tipo'] = $filter_tipo;
if ($sort !== 'date_desc') $link_params['sort'] = $sort;


// --- Lógica de Paginação (MODIFICADA para incluir filtros) ---
$itens_por_pagina = 10;
$sql_total = "SELECT COUNT(m.id) FROM matriculas_geradas m $where_sql";
$stmt_total = $pdo->prepare($sql_total);
$stmt_total->execute($where_params);
$total_itens = $stmt_total->fetchColumn();

$total_paginas = ceil($total_itens / $itens_por_pagina);
$total_paginas = max($total_paginas, 1);
$pagina_atual = filter_input(INPUT_GET, 'page', filter: FILTER_VALIDATE_INT) ?? 1;
if ($pagina_atual < 1 || $pagina_atual > $total_paginas) $pagina_atual = 1;
$offset = ($pagina_atual - 1) * $itens_por_pagina;
?>
<!DOCTYPE html>
<html lang="pt-br">
<head>
    <link rel="shortcut icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <link rel="icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gerador de Matrículas - Reserve Aqui</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="registro/global.css">
    
    <style>
        /* 🐞 --- CORREÇÃO DO CSS --- 🐞 */
        /* O contêiner do filtro agora usa o tema escuro */
        .form-filtros-container {
            background-color: rgba(0, 0, 0, 0.1); /* Fundo escuro, igual o da tabela */
            padding: 1.5rem;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.1); /* Borda escura, igual o da tabela */
        }
        .form-filtros-container .botao-acessar {
            height: 100%; 
        }
        
        /* Os labels (rótulos) do filtro agora usam o texto claro do tema */
        .form-filtros-container .rotulo-campo {
            color: var(--cor-texto-secundario); /* Cor do tema escuro */
            font-size: 0.9rem;
            margin-bottom: 0.5rem;
            display: block;
        }

        /* Os inputs (selects) continuam com fundo branco, o que está correto */
        .form-filtros-container .campo-input {
             background-color: #fff;
             color: #333;
        }
        /* 🐞 --- FIM DA CORREÇÃO --- 🐞 */
    </style>
</head>
<body>
    <main class="conteudo-principal">
        <div id="painel-gerador" class="gerenciador-container"> 
            
            <h2>Gerador de Matrículas</h2>
            <p class="subtitulo-form">Gere e gerencie matrículas para novos usuários do sistema.</p>

            <?php
                render_flash();
            ?>
            
            <form id="form-gerar-matricula" action="scripts/processa_geracao_matricula.php" method="post" class="mt-4">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                
                <div id="form-gerador-linha">
                    <div id="form-grupo-select">
                        <label for="tipo_matricula" class="rotulo-campo">Tipo de Matrícula</label>
                        <select name="tipo_matricula" id="tipo_matricula" class="campo-input" required>
                            <option value="">Selecione o tipo de usuário</option>
                            <option value="PROF">Professor</option>
                            <option value="GEST">Gestor/Administrador</option>
                        </select>
                    </div>
                    
                    <button type="submit" id="btn-gerar-matricula" class="botao-acessar">
                        <i class="fas fa-plus-circle me-2"></i>Gerar Nova Matrícula
                    </button>
                </div>
            </form>
            
            <hr class="separador-gerador">

            <form method="get" action="" class="form-filtros-container mb-4" id="form-filtros-container">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label for="filter_tipo" class="form-label rotulo-campo">Filtrar por Tipo</label>
                        <select name="filter_tipo" id="filter_tipo" class="campo-input">
                            <option value="all" <?php echo ($filter_tipo == 'all') ? 'selected' : ''; ?>>Todos os Tipos</option>
                            <option value="PROF" <?php echo ($filter_tipo == 'PROF') ? 'selected' : ''; ?>>Professor</option>
                            <option value="GEST" <?php echo ($filter_tipo == 'GEST') ? 'selected' : ''; ?>>Gestor</option>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="sort" class="form-label rotulo-campo">Ordenar por</label>
                        <select name="sort" id="sort" class="campo-input">
                            <option value="date_desc" <?php echo ($sort == 'date_desc') ? 'selected' : ''; ?>>Mais Recentes (Padrão)</option>
                            <option value="date_asc" <?php echo ($sort == 'date_asc') ? 'selected' : ''; ?>>Mais Antigos</option>
                            <option value="type_asc" <?php echo ($sort == 'type_asc') ? 'selected' : ''; ?>>Tipo</option>
                            <option value="status_asc" <?php echo ($sort == 'status_asc') ? 'selected' : ''; ?>>Status</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="botao-acessar w-100">
                            <i class="fas fa-filter me-1"></i>Aplicar
                        </button>
                    </div>
                </div>
            </form>
            <div class="tabela-container">
                <h3 class="mb-4">Matrículas Recentes</h3>
                <div class="tabela-matriculas">
                    <table>
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Matrícula</th>
                                <th>Tipo</th>
                                <th>Data Geração</th>
                                <th>Status</th>
                                <th>Usuário</th>
                                <th>Ações</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            try {
                                $sql = "SELECT m.id, m.matricula, m.tipo_usuario, m.data_criacao, m.usado,
                                        IFNULL(u.nome_completo, 'Não utilizado') as usuario
                                        FROM matriculas_geradas m
                                        LEFT JOIN usuarios u ON m.matricula = u.matricula
                                        $where_sql
                                        ORDER BY $order_by_sql
                                        LIMIT :limit OFFSET :offset";
                                
                                $stmt = $pdo->prepare($sql);
                                
                                foreach ($where_params as $key => $value) {
                                    $stmt->bindValue($key, $value, PDO::PARAM_STR);
                                }
                                
                                $stmt->bindValue(':limit', $itens_por_pagina, PDO::PARAM_INT);
                                $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
                                
                                $stmt->execute();
                                
                                if ($stmt->rowCount() == 0 && $total_itens > 0) {
                                      echo "<tr><td colspan='7' class='text-center'>Nenhum resultado encontrado para esta página ou filtro.</td></tr>";
                                } elseif ($stmt->rowCount() == 0) {
                                      echo "<tr><td colspan='7' class='text-center'>Nenhuma matrícula gerada ainda.</td></tr>";
                                }

                                while ($row = $stmt->fetch()) {
                                    // 🐞 CORREÇÃO DO BUG DE EXIBIÇÃO:
                                    // O banco salva 'professor' ou 'admin', não 'PROF'.
                                    $tipo = ($row['tipo_usuario'] == 'professor') ? 'Professor' : 'Gestor';
                                    
                                    $status = $row['usado'] ? '<span class="status-usado">Em uso</span>' : '<span class="status-disponivel">Disponível</span>';
                                    echo "<tr>";
                                    echo "<td>#{$row['id']}</td>";
                                    echo "<td>{$row['matricula']}</td>";
                                    echo "<td>{$tipo}</td>";
                                    echo "<td>" . date('d/m/Y H:i', strtotime($row['data_criacao'])) . "</td>";
                                    echo "<td>{$status}</td>";
                                    echo "<td>" . htmlspecialchars($row['usuario']) . "</td>"; // Adicionado htmlspecialchars
                                    echo "<td>";
                                    echo "<form method='post' action='scripts/delete_matricula.php' onsubmit=\"return confirm('Confirma excluir a matrícula {$row['matricula']}? Esta ação também removerá o usuário associado, se houver.');\">";
                                    echo "<input type='hidden' name='csrf_token' value='{$_SESSION['csrf_token']}'>";
                                    echo "<input type='hidden' name='id' value='{$row['id']}'>";
                                    echo "<button type='submit' class='btn-text-danger'><i class='fas fa-trash-alt'></i></button>";
                                    echo "</form>";
                                    echo "</td>";
                                    echo "</tr>";
                                }
                            } catch (PDOException $e) {
                                error_log("Erro em gerarmatriculas.php: " . $e->getMessage()); // Log do erro
                                echo "<tr><td colspan='7' class='text-center'>Erro ao carregar matrículas</td></tr>";
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <nav class="paginacao" aria-label="Navegação de página">
                <?php
                // Constrói os links de paginação mantendo os filtros
                $prev_page_params = array_merge($link_params, ['page' => max(1, $pagina_atual - 1)]);
                $next_page_params = array_merge($link_params, ['page' => min($total_paginas, $pagina_atual + 1)]);
                ?>
                <a href="?<?php echo http_build_query($prev_page_params); ?>" 
                   class="<?php echo ($pagina_atual <= 1) ? 'disabled' : ''; ?>" aria-label="Anterior">
                    <i class="fas fa-chevron-left"></i>
                </a>
                
                <span>Página <?php echo $pagina_atual; ?> de <?php echo $total_paginas; ?></span>
                
                <a href="?<?php echo http_build_query($next_page_params); ?>" 
                   class="<?php echo ($pagina_atual >= $total_paginas) ? 'disabled' : ''; ?>" aria-label="Próxima">
                    <i class="fas fa-chevron-right"></i>
                </a>
            </nav>
            </div>
    </main>
</body>
</html>