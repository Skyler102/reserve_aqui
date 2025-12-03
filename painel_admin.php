<?php
require_once __DIR__ . '/includes/session_sec.php';
require_once __DIR__ . '/includes/db_conexao.php';
require_once __DIR__ . '/includes/bib.php';

verificar_admin();
gerar_cabecalho('Painel Administrativo');

// ======================================================================
// ⭐️ NOVAS VARIÁVEIS DE ORDENAÇÃO E PAGINAÇÃO
// ======================================================================
$sort_col = filter_input(INPUT_GET, 'sort', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'data';
$sort_order = filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'DESC';
// ⭐️ Lógica de 'per_page' atualizada para usar o nome do parâmetro correto
$per_page = filter_input(INPUT_GET, 'per_page_reservas', FILTER_VALIDATE_INT) ?? 10;
$pagina_atual = filter_input(INPUT_GET, 'page_reservas', FILTER_VALIDATE_INT) ?? 1;
// ⭐️ Captura do termo de busca (header envia 'busca')
$busca = trim((string) (filter_input(INPUT_GET, 'busca', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''));

// Mapeia colunas amigáveis para colunas do DB
$sort_map = [
    'usuario' => 'u.nome_completo',
    'recurso' => 'r.nome',
    'finalidade' => 'd.nome',
    'data' => 'a.data_hora_inicio',
    'status' => 'a.status'
];
$order_by_sql = ($sort_map[$sort_col] ?? 'a.data_hora_inicio') . ' ' . (strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC');


// ======================================================================
// ⭐️ FUNÇÃO DE AGRUPAMENTO (copiada para cá)
// ======================================================================
if (!function_exists('agrupar_agendamentos')) {
    function agrupar_agendamentos($agendamentos) {
        $agrupados = [];
        foreach ($agendamentos as $ag) {
            $grupo_key = $ag['grupo_recorrencia_id'] ?? 'unico_' . $ag['id'];
            $agrupados[$grupo_key]['instancias'][] = $ag;
            if (!isset($agrupados[$grupo_key]['dados_comuns'])) {
                $agrupados[$grupo_key]['dados_comuns'] = $ag;
            }
        }
        return $agrupados;
    }
}

// ======================================================================
// ⭐️ LÓGICA: "GERENCIAR RESERVAS" (Tabela principal do Admin)
// ======================================================================

// Busca TODOS os agendamentos do sistema
$sql_admin_todos = "
    SELECT 
        a.id, a.motivo, a.status, a.data_hora_inicio, a.data_hora_fim, a.tipo_agendamento, a.id_usuario, a.grupo_recorrencia_id,
        u.nome_completo AS usuario_nome,
        r.nome AS recurso_nome,
        d.nome AS disciplina_nome,
        t.nome AS turma_nome
    FROM agendamentos a 
    JOIN usuarios u ON a.id_usuario = u.id
    JOIN recursos r ON a.id_recurso = r.id
    LEFT JOIN disciplinas d ON a.id_disciplina = d.id
    LEFT JOIN turmas t ON a.id_turma = t.id
    ORDER BY $order_by_sql, a.grupo_recorrencia_id";

$stmt_admin_todos = $pdo->prepare($sql_admin_todos);
$stmt_admin_todos->execute();
$admin_agendamentos_lista = $stmt_admin_todos->fetchAll(PDO::FETCH_ASSOC);

// ⭐️ FILTRO EM PHP: Se houver busca, filtra por qualquer campo (recurso, usuário, disciplina, status, motivo) OU por dia da semana
if ($busca !== '') {
    $busca_lower = strtolower($busca);
    $admin_agendamentos_lista = array_filter($admin_agendamentos_lista, function($agendamento) use ($busca_lower) {
        // Verifica se o termo aparece em qualquer um destes campos
        $matches_recurso = stripos($agendamento['recurso_nome'], $busca_lower) !== false;
        $matches_usuario = stripos($agendamento['usuario_nome'], $busca_lower) !== false;
        $matches_disciplina = stripos($agendamento['disciplina_nome'] ?? '', $busca_lower) !== false;
        $matches_status = stripos($agendamento['status'], $busca_lower) !== false;
        $matches_motivo = stripos($agendamento['motivo'] ?? '', $busca_lower) !== false;
        
        // Também verifica o dia da semana em português
        $dia_semana = strtolower(formatar_data_br($agendamento['data_hora_inicio'], 'EEEE'));
        $matches_dia = stripos($dia_semana, $busca_lower) !== false;
        
        // Retorna verdadeiro se qualquer um dos campos ou o dia da semana contiver o termo
        return $matches_recurso || $matches_usuario || $matches_disciplina || $matches_status || $matches_motivo || $matches_dia;
    });
}

// AGRUPA os resultados
$admin_agendamentos_agrupados = agrupar_agendamentos($admin_agendamentos_lista);

// FAZ A PAGINAÇÃO em cima dos GRUPOS
$total_admin_grupos = count($admin_agendamentos_agrupados);
$total_admin_paginas = max(1, ceil($total_admin_grupos / $per_page));
$pagina_atual = min($pagina_atual, $total_admin_paginas); // Corrige se a página for inválida
$admin_offset = ($pagina_atual - 1) * $per_page;

// Fatiar o array de grupos para a página atual
$admin_grupos_paginados = array_slice($admin_agendamentos_agrupados, $admin_offset, $per_page, true);

?>

<!-- ⭐️ ESTILO DO ACCORDION (copiado para cá) -->
<style>
    .accordion-toggle[aria-expanded="true"] .fa-chevron-right {
        transform: rotate(90deg);
        transition: transform 0.2s ease-in-out;
    }
    .accordion-toggle[aria-expanded="false"] .fa-chevron-right {
        transform: rotate(0deg);
        transition: transform 0.2s ease-in-out;
    }
    .table > :not(caption) > * > .accordion-body {
        padding: 0;
        border-top: none; 
    }
    .table tr.accordion-toggle + tr > td {
        border-top: none !important;
        padding-top: 0;
    }
    .table tr.accordion-toggle { cursor: pointer; }
    .table tr.tr-unico { cursor: default; }
    .btn-acao-individual { font-size: 0.8rem; }
    
    /* Novos estilos para botões de seleção */
    .btn-selecao-acao {
        transition: all 0.2s ease;
    }
    .btn-selecao-acao.selecionado {
        box-shadow: 0 0 8px rgba(0,0,0,0.3) inset;
    }
    .btn-selecao-acao.selecionado.aprovar {
        background-color: #28a745;
        border-color: #28a745;
        color: white;
    }
    .btn-selecao-acao.selecionado.recusar {
        background-color: #ffc107;
        border-color: #ffc107;
        color: black;
    }
    .btn-selecao-acao.selecionado.deletar {
        background-color: #dc3545;
        border-color: #dc3545;
        color: white;
    }
</style>

<main id="conteudo-principal" class="container mt-4 mb-5">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap">
        <div>
            <h2 class="h3 fw-bold">Painel Administrativo</h2>
            <p class="text-muted">Gerencie recursos, reservas, turmas e disciplinas.</p>
        </div>
        
        <!-- 
        ======================================================
        ⭐️ BOTÕES REAGRUPADOS CONFORME SOLICITADO
        ======================================================
        -->
        <div class="mt-2 mt-md-0 d-flex gap-2">
            <!-- Botão principal mantido -->
            <a href="formulario_novo_agendamento.php" class="btn btn-acao shadow-sm">+ Nova Reserva</a>
            
            <!-- Novo Dropdown de Gerenciamento -->
            <div class="dropdown">
                <button class="btn btn-outline-secondary shadow-sm dropdown-toggle" type="button" id="adminGerenciarMenu" data-bs-toggle="dropdown" aria-expanded="false" title="Gerenciar">
                    <i class="fas fa-cog"></i> <!-- Ícone de "engrenagem" para gerenciamento -->
                    <span class="visually-hidden">Gerenciar</span>
                </button>
                
                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="adminGerenciarMenu">
                    <li>
                        <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#modalAdicionar">
                            <i class="fas fa-plus-circle fa-fw me-2"></i> Adicionar Recursos
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#modalRecursos">
                            <i class="fas fa-edit fa-fw me-2"></i> Gerenciar Recursos
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#modalTurmas">
                            <i class="fas fa-users fa-fw me-2"></i> Gerenciar Turmas
                        </button>
                    </li>
                    <li>
                        <button class="dropdown-item" type="button" data-bs-toggle="modal" data-bs-target="#modalDisciplinas">
                            <i class="fas fa-book fa-fw me-2"></i> Gerenciar Disciplinas
                        </button>
                    </li>
                </ul>
            </div>
        </div>
        <!-- ⭐️ FIM DOS BOTÕES REAGRUPADOS -->
        
    </div>
    
    <?php render_flash(); ?>

    <!-- 
      ⭐️ BLOCO DE GERENCIAR RESERVAS MODIFICADO
    -->
    <div class="card shadow-sm border-0 mb-4">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap">
            <h5 class="mb-0 h5 fw-bold me-3">Gerenciar Reservas</h5>
             <!-- ⭐️ NOVO: Seletor de Itens por Página -->
            <?php seletor_itens_por_pagina($per_page, [10, 25, 50, 100], 'per_page_reservas'); ?>
        </div>
        <!-- ⭐️ ID ADICIONADO AQUI para o JavaScript de ações funcionar -->
        <div class="card-body p-0" id="container-reservas-admin">
            <!-- ⭐️ BOTÕES DE AÇÃO EM LOTE -->
            <div id="bulk-actions-bar" class="p-3 border-bottom bg-light" style="display: none;">
                <div class="d-flex gap-2 align-items-center flex-wrap">
                    <span class="text-muted">Selecionados: <strong id="count-selected">0</strong></span>
                    <button type="button" class="btn btn-sm btn-primary" id="btn-aplicar-lote" onclick="executarAcaoLoteMista()">
                        <i class="fas fa-check me-1"></i> Aplicar Ações Selecionadas
                    </button>
                </div>
            </div>
            
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 20px;"></th> <!-- Ícone -->
                             <!-- ⭐️ NOVOS: Cabeçalhos Ordenáveis -->
                            <?php th_sortable('Usuário', 'usuario', $sort_col, $sort_order); ?>
                            <?php th_sortable('Recurso', 'recurso', $sort_col, $sort_order); ?>
                            <?php th_sortable('Finalidade', 'finalidade', $sort_col, $sort_order); ?>
                            <?php th_sortable('Data/Hora', 'data', $sort_col, $sort_order); ?>
                            <th class="text-center">Tipo</th>
                            <?php th_sortable('Status', 'status', $sort_col, $sort_order); ?>
                            <th class="text-center">Ações</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($admin_grupos_paginados)): ?>
                            <tr><td colspan="8" class="text-center py-3 text-muted">Nenhuma reserva encontrada.</td></tr>
                        <?php else: ?>
                            <?php foreach ($admin_grupos_paginados as $grupo_key => $grupo): ?>
                                <?php
                                    $instancias = $grupo['instancias'];
                                    $dados_comuns = $grupo['dados_comuns'];
                                    $e_recorrente = count($instancias) > 1;
                                    $collapse_id = 'grupo-admin-' . preg_replace('/[^a-zA-Z0-9]/', '', $grupo_key);
                                ?>
                                <!-- LINHA PRINCIPAL (GATILHO) -->
                                <tr 
                                    class="<?= $e_recorrente ? 'accordion-toggle' : 'tr-unico' ?>" 
                                    <?php if ($e_recorrente): ?>
                                        data-bs-toggle="collapse" 
                                        data-bs-target="#<?= $collapse_id ?>" 
                                        aria-expanded="false" 
                                        aria-controls="<?= $collapse_id ?>"
                                    <?php endif; ?>
                                >
                                    <td>
                                        <?php if ($e_recorrente): ?>
                                            <i class="fas fa-chevron-right"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($dados_comuns['usuario_nome']) ?></td>
                                    <td><?= htmlspecialchars($dados_comuns['recurso_nome']) ?></td>
                                    <td>
                                        <?php if (!empty($dados_comuns['disciplina_nome'])): ?>
                                            <strong><?= htmlspecialchars($dados_comuns['disciplina_nome']) ?></strong><br>
                                            <small class="text-muted"><?= htmlspecialchars($dados_comuns['turma_nome']) ?></small>
                                        <?php else: ?>
                                            <?= htmlspecialchars($dados_comuns['motivo'] ?: 'N/A') ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <!-- ⭐️ LÓGICA DE DATA/HORA ATUALIZADA -->
                                        <?php if ($e_recorrente): ?>
                                            <?php
                                                $dia_semana_pt = formatar_data_br($instancias[0]['data_hora_inicio'], 'EEEE');
                                            ?>
                                            <strong><?= $dia_semana_pt ?> (<?= count($instancias) ?>x)</strong><br>
                                            <small>
                                                <?= formatar_data_br(end($instancias)['data_hora_inicio'], 'd/MM/y') ?>
                                                - <?= formatar_data_br(reset($instancias)['data_hora_inicio'], 'd/MM/y') ?>
                                            </small>
                                        <?php else: ?>
                                            <strong><?= formatar_data_br($dados_comuns['data_hora_inicio'], 'd/MM/Y') ?></strong><br>
                                            <small class="text-muted">
                                                <?= formatar_data_br($dados_comuns['data_hora_inicio'], 'HH:mm') ?>
                                                - <?= formatar_data_br($dados_comuns['data_hora_fim'], 'HH:mm') ?>
                                            </small>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-<?= $dados_comuns['tipo_agendamento'] === 'fixo' ? 'info' : 'light text-dark' ?> badge-tipo">
                                            <?= $dados_comuns['tipo_agendamento'] === 'fixo' ? 'Fixo' : 'Único' ?>
                                        </span>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge status-<?= $dados_comuns['status'] ?>"><?= ucfirst($dados_comuns['status']) ?></span>
                                    </td>
                                    <td class="text-center">
                                        <div class="d-flex gap-1 justify-content-center align-items-center">
                                            <!-- Botões de seleção estilo ação -->
                                            <?php if ($dados_comuns['status'] === 'pendente'): ?>
                                                <button class="btn btn-sm btn-outline-success btn-selecao-acao" data-id="<?= $dados_comuns['id'] ?>" data-grupo-id="<?= $e_recorrente ? $dados_comuns['grupo_recorrencia_id'] : '' ?>" data-acao="aprovar" title="Selecionar para aceitar"><i class="fas fa-check"></i></button>
                                                <button class="btn btn-sm btn-outline-warning btn-selecao-acao" data-id="<?= $dados_comuns['id'] ?>" data-grupo-id="<?= $e_recorrente ? $dados_comuns['grupo_recorrencia_id'] : '' ?>" data-acao="recusar" title="Selecionar para recusar"><i class="fas fa-times"></i></button>
                                            <?php endif; ?>
                                            <button class="btn btn-sm btn-outline-danger btn-selecao-acao" data-id="<?= $dados_comuns['id'] ?>" data-grupo-id="<?= $e_recorrente ? $dados_comuns['grupo_recorrencia_id'] : '' ?>" data-acao="deletar" title="Selecionar para deletar"><i class="fas fa-trash-alt"></i></button>
                                        </div>
                                    </td>
                                </tr>
                                
                                <!-- LINHA EXPANSÍVEL (CONTEÚDO) -->
                                <?php if ($e_recorrente): ?>
                                    <tr>
                                        <td colspan="8" class="p-0" style="border-top: none;"> 
                                            <div id="<?= $collapse_id ?>" class="collapse accordion-body">
                                                <div class="p-3" style="background-color: #f8f9fa;">
                                                    <h6 class="mb-2">Instâncias Individuais (<?= count($instancias) ?>)</h6>
                                                    <ul class="list-group">
                                                        <?php foreach ($instancias as $instancia): ?>
                                                            <li class="list-group-item d-flex justify-content-between align-items-center">
                                                                <div>
                                                                    <i class="fas fa-calendar-day me-2"></i>
                                                                    <!-- ⭐️ TRADUÇÃO APLICADA AQUI -->
                                                                    <strong><?= formatar_data_br($instancia['data_hora_inicio'], 'EEEE, d/MM/Y') ?></strong>
                                                                    <span class="text-muted ms-2">
                                                                        (<?= formatar_data_br($instancia['data_hora_inicio'], 'HH:mm') ?>
                                                                        - <?= formatar_data_br($instancia['data_hora_fim'], 'HH:mm') ?>)
                                                                    </span>
                                                                    <span class="badge status-<?= $instancia['status'] ?> ms-2"><?= ucfirst($instancia['status']) ?></span>
                                                                </div>
                                                                <!-- Ações para o item INDIVIDUAL -->
                                                                <div class="d-flex gap-1 align-items-center">
                                                                    <!-- Botões de seleção estilo ação -->
                                                                    <?php if ($instancia['status'] === 'pendente'): ?>
                                                                        <button class="btn btn-sm btn-outline-success btn-selecao-acao" data-id="<?= $instancia['id'] ?>" data-acao="aprovar" title="Selecionar para aceitar"><i class="fas fa-check"></i></button>
                                                                        <button class="btn btn-sm btn-outline-warning btn-selecao-acao" data-id="<?= $instancia['id'] ?>" data-acao="recusar" title="Selecionar para recusar"><i class="fas fa-times"></i></button>
                                                                    <?php endif; ?>
                                                                    <button class="btn btn-sm btn-outline-danger btn-selecao-acao" data-id="<?= $instancia['id'] ?>" data-acao="deletar" title="Selecionar para deletar"><i class="fas fa-trash-alt"></i></button>
                                                                </div>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endif; ?>

                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- ⭐️ Paginação (Reservas Admin) ATUALIZADA -->
                <nav class="paginacao" aria-label="Navegação de página">
                    <a href="<?php echo construir_query_string(['page_reservas' => max(1, $pagina_atual - 1)]); ?>" 
                       class="<?php echo ($pagina_atual <= 1) ? 'disabled' : ''; ?>" aria-label="Anterior">
                        <i class="fas fa-chevron-left"></i>
                    </a>
                    <span>Página <?php echo $pagina_atual; ?> de <?php echo $total_admin_paginas; ?></span>
                    <a href="<?php echo construir_query_string(['page_reservas' => min($total_admin_paginas, $pagina_atual + 1)]); ?>" 
                       class="<?php echo ($pagina_atual >= $total_admin_paginas) ? 'disabled' : ''; ?>" aria-label="Próxima">
                        <i class="fas fa-chevron-right"></i>
                    </a>
                </nav>
        </div>
    </div>
    
    
    <!-- ====================================================== -->
    <!-- MODAIS DE RECURSOS, TURMAS, DISCIPLINAS (SEM ALTERAÇÃO) -->
    <!-- ====================================================== -->

    <!-- MODAL DE ADICIONAR RECURSOS -->
    <div class="modal fade" id="modalAdicionar" tabindex="-1" aria-labelledby="modalAdicionarLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="modalAdicionarLabel">Adicionar Recursos</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">
                    <form id="form-recursos">
                        <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                        <div class="mb-3"><label class="form-label">Nome</label><input type="text" name="nome" class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Tipo</label><select name="tipo" class="form-select" required><option value="laboratorio">Laboratório</option><option value="quadra">Quadra</option><option value="auditorio">Auditório</option><option value="sala">Sala</option></select></div>
                        <div class="mb-3"><label class="form-label">Localização</label><input type="text" name="localizacao" class="form-control" required></div>
                        <div class="mb-3"><label class="form-label">Capacidade</label><input type="number" name="capacidade" class="form-control" min="1"></div>
                        <div class="mb-3"><label class="form-label">Descrição</label><textarea name="descricao" class="form-control" rows="3"></textarea></div>
                        <div class="d-flex justify-content-end"><button type="submit" class="btn btn-primary">Salvar Recurso</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    
    <!-- MODAL DE GERENCIAR RECURSOS -->
    <div class="modal fade" id="modalRecursos" tabindex="-1" aria-labelledby="modalRecursosLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="modalRecursosLabel">Gerenciar Recursos</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">
                    <div id="lista-recursos"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL DE GERENCIAR TURMAS -->
    <div class="modal fade" id="modalTurmas" tabindex="-1" aria-labelledby="modalTurmasLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="modalTurmasLabel">Gerenciar Turmas</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">
                    <form id="form-turma" class="mb-4">
                        <div class="input-group">
                            <input type="text" name="nome" class="form-control" placeholder="Nome da nova turma" required>
                            <button type="submit" class="btn btn-acao">Adicionar</button>
                        </div>
                    </form>
                    <hr>
                    <h5 class="mt-4">Turmas Cadastradas</h5>
                    <div id="lista-turmas"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- MODAL DE GERENCIAR DISCIPLINAS -->
    <div class="modal fade" id="modalDisciplinas" tabindex="-1" aria-labelledby="modalDisciplinasLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="modalDisciplinasLabel">Gerenciar Disciplinas</h5><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
                <div class="modal-body">
                    <form id="form-disciplina" class="mb-4">
                        <div class="input-group">
                            <input type="text" name="nome" class="form-control" placeholder="Nome da nova disciplina" required>
                            <button type="submit" class="btn btn-acao">Adicionar</button>
                        </div>
                    </form>
                    <hr>
                    <h5 class="mt-4">Disciplinas Cadastradas</h5>
                    <div id="lista-disciplinas"></div>
                </div>
            </div>
        </div>
    </div>
</main>

<?php gerar_rodape(); ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    
    // NOVO: Função helper para escapar HTML e prevenir XSS
    const escapeHTML = (str) => str ? String(str).replace(/[&<>"']/g, match => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'
    }[match])) : '';

    // --- ⭐️ LÓGICA ATUALIZADA PARA GERENCIAR RESERVAS ---
    
    // O carregamento agora é feito por PHP. 
    // Vamos manter apenas os listeners de AÇÃO
    
    const containerReservasAdminEl = document.getElementById('container-reservas-admin');
    
    // --- LÓGICA PARA ADICIONAR E GERENCIAR RECURSOS (sem alterações) ---

    const modalAdicionarRecursoEl = document.getElementById('modalAdicionar');
    const formRecursosEl = document.getElementById('form-recursos');
    const modalGerenciarRecursosEl = document.getElementById('modalRecursos');
    const listaRecursosEl = document.getElementById('lista-recursos');
    const RECURSOS_API_URL = `${BASE_URL}/api/recursos.php`;

    // 1. Lógica para Adicionar um novo recurso
    formRecursosEl?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const formData = new FormData(formRecursosEl);
        
        try {
            const res = await fetch(RECURSOS_API_URL, { method: 'POST', body: formData });
            const data = await res.json();

            if (!res.ok || !data.success) throw new Error(data.error || 'Falha ao salvar o recurso.');

            formRecursosEl.reset();
            const modalInstance = bootstrap.Modal.getInstance(modalAdicionarRecursoEl);
            modalInstance.hide();
            alert('Recurso adicionado com sucesso!');
            window.location.reload(); 
        } catch (err) {
            console.error('Erro ao adicionar recurso:', err);
            alert(`Erro ao salvar: ${err.message}`);
        }
    });

    // 2. Lógica para Gerenciar (Listar e Ativar/Desativar) recursos
    const carregarRecursos = async () => {
        if (!listaRecursosEl) return;
        listaRecursosEl.innerHTML = '<p class="text-center py-3">Carregando recursos...</p>';
        try {
            const res = await fetch(`${RECURSOS_API_URL}?list=1`, { cache: 'no-store' });
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.error || 'Erro na API de recursos.');

            if (data.items.length === 0) {
                listaRecursosEl.innerHTML = '<p class="text-center text-muted">Nenhum recurso cadastrado.</p>';
                return;
            }

            const tabelaHtml = `
                <table class="table table-hover align-middle">
                    <thead>
                        <tr>
                            <th>Nome</th>
                            <th>Tipo</th>
                            <th>Localização</th>
                            <th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        ${data.items.map(item => `
                            <tr>
                                <td>${escapeHTML(item.nome)}</td>
                                <td>${escapeHTML(item.tipo_recurso)}</td>
                                <td>${escapeHTML(item.localizacao)}</td>
                                <td class="text-center">
                                    <div class="form-check form-switch d-inline-block">
                                        <input 
                                            class="form-check-input" 
                                            type="checkbox" 
                                            role="switch" 
                                            id="toggle-recurso-${item.id}" 
                                            ${item.ativo ? 'checked' : ''}
                                            data-action="toggle_status"
                                            data-id="${item.id}"
                                            data-status="${item.ativo ? 0 : 1}"
                                        >
                                        <label class="form-check-label" for="toggle-recurso-${item.id}">
                                            ${item.ativo ? 'Ativo' : 'Inativo'}
                                        </label>
                                    </div>
                                </td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
            listaRecursosEl.innerHTML = tabelaHtml;
        } catch (e) {
            console.error('Falha ao carregar recursos:', e);
            listaRecursosEl.innerHTML = '<div class="alert alert-danger">Erro ao carregar dados dos recursos.</div>';
        }
    };
    
    modalGerenciarRecursosEl?.addEventListener('shown.bs.modal', carregarRecursos);
    
    listaRecursosEl?.addEventListener('click', async (e) => {
        const toggle = e.target.closest('input[data-action="toggle_status"]');
        if (!toggle) return;

        const { id, status } = toggle.dataset;
        try {
            const res = await fetch(`${RECURSOS_API_URL}?acao=toggle_status&id=${id}&status=${status}`);
            const data = await res.json();
            if (!res.ok || !data.success) throw new Error(data.error || 'Falha ao atualizar status.');
            
            await carregarRecursos(); // Recarrega a lista dentro do modal
            
        } catch (err) {
            console.error('Erro ao mudar status do recurso:', err);
            alert(`Erro ao mudar status: ${err.message}`);
        }
    });

    // --- LÓGICA REUTILIZÁVEL PARA TURMAS E DISCIPLINAS (sem alterações) ---
    const configurarGerenciador = ({ modalId, formId, listaId, apiUrl, nomeEntidade }) => {
        const modalEl = document.getElementById(modalId);
        const formEl = document.getElementById(formId);
        const listaEl = document.getElementById(listaId);

        if (!modalEl || !formEl || !listaEl) return;

        const carregarItens = async () => {
            listaEl.innerHTML = `<p class="text-center">Carregando...</p>`;
            try {
                const res = await fetch(`${apiUrl}?list=1`, { cache: 'no-store' });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.error || 'Erro na API.');

                if (data.items.length === 0) {
                    listaEl.innerHTML = `<p class="text-center text-muted">Nenhum(a) ${nomeEntidade.toLowerCase()} cadastrado(a).</p>`;
                    return;
                }

                const listaHtml = data.items.map(item => `
                    <div class="d-flex justify-content-between align-items-center p-2 border-bottom">
                        <span>${escapeHTML(item.nome)}</span>
                        <button class="btn btn-sm btn-danger" data-action="deletar" data-id="${item.id}">
                            <i class="fas fa-trash-alt"></i>
                        </button>
                    </div>
                `).join('');
                listaEl.innerHTML = listaHtml;
            } catch (e) {
                console.error(`Falha ao carregar ${nomeEntidade.toLowerCase()}s:`, e);
                listaEl.innerHTML = `<div class="alert alert-danger">Erro ao carregar dados.</div>`;
            }
        };

        formEl.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(formEl);
            try {
                const res = await fetch(apiUrl, { method: 'POST', body: formData });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.error || 'Falha ao salvar.');
                
                formEl.reset();
                await carregarItens();
            } catch (e) {
                console.error(`Falha ao salvar ${nomeEntidade.toLowerCase()}:`, e);
                alert(`Erro ao salvar: ${e.message}`);
            }
        });

        listaEl.addEventListener('click', async (e) => {
            const btn = e.target.closest('button[data-action="deletar"]');
            if (!btn) return;

            const id = btn.dataset.id;
            if (confirm(`Deseja realmente deletar esta ${nomeEntidade.toLowerCase()}?`)) {
                try {
                    const res = await fetch(`${apiUrl}?acao=deletar&id=${id}`);
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.error || 'Falha ao deletar.');

                    await carregarItens();
                } catch (e) {
                    console.error(`Falha ao deletar ${nomeEntidade.toLowerCase()}:`, e);
                    alert(`Erro ao deletar: ${e.message}`);
                }
            }
        });

        modalEl.addEventListener('shown.bs.modal', carregarItens);
    };

    // Configurar o gerenciador para TURMAS
    configurarGerenciador({
        modalId: 'modalTurmas',
        formId: 'form-turma',
        listaId: 'lista-turmas',
        apiUrl: `${BASE_URL}/api/turmas.php`,
        nomeEntidade: 'Turma'
    });

    // Configurar o gerenciador para DISCIPLINAS
    configurarGerenciador({
        modalId: 'modalDisciplinas',
        formId: 'form-disciplina',
        listaId: 'lista-disciplinas',
        apiUrl: `${BASE_URL}/api/disciplinas.php`,
        nomeEntidade: 'Disciplina'
    });

    // ⭐️ SISTEMA DE SELEÇÃO COM BOTÕES ESTILO AÇÃO - REESCRITO DO ZERO
    const bulkActionsBar = document.getElementById('bulk-actions-bar');
    const countSelected = document.getElementById('count-selected');
    const container = document.getElementById('container-reservas-admin');
    
    const selecoes = {}; // {id: 'acao'}

    // Função para atualizar a contagem
    function atualizarContagem() {
        const total = Object.keys(selecoes).length;
        countSelected.textContent = total;
        bulkActionsBar.style.display = total > 0 ? 'block' : 'none';
    }

    // Listener SIMPLES em todos os botões de seleção
    document.addEventListener('click', function(e) {
        const btn = e.target.closest('.btn-selecao-acao');
        if (!btn) return;

        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        
        const id = btn.dataset.id;
        const grupoId = btn.dataset.grupoId;
        const acao = btn.dataset.acao;
        // Usar grupo_id como chave se existir, senão usar id
        const chave = grupoId && grupoId.trim() ? `grupo_${grupoId}` : id;

        // Se já estava selecionado com essa ação, desseleciona
        if (selecoes[chave] && selecoes[chave].acao === acao) {
            delete selecoes[chave];
            btn.classList.remove('selecionado', acao);
        } else {
            // Remove outros botões do mesmo agendamento/grupo
            const seletorOutrosBotoes = grupoId && grupoId.trim() 
                ? `.btn-selecao-acao[data-grupo-id="${grupoId}"]`
                : `.btn-selecao-acao[data-id="${id}"]`;
            document.querySelectorAll(seletorOutrosBotoes).forEach(b => {
                b.classList.remove('selecionado', 'aprovar', 'recusar', 'deletar');
            });

            // Seleciona este botão
            selecoes[chave] = { id: id, grupoId: grupoId, acao: acao };
            btn.classList.add('selecionado', acao);
        }

        atualizarContagem();
    }, true); // Usar capture phase para garantir que pega antes do accordion

    // Função para executar ação mista
    window.executarAcaoLoteMista = function() {
        if (Object.keys(selecoes).length === 0) {
            alert('Nenhum agendamento selecionado');
            return;
        }

        // Contar por tipo de ação
        const acoes = {};
        Object.values(selecoes).forEach(item => {
            const acao = item.acao;
            acoes[acao] = (acoes[acao] || 0) + 1;
        });

        const resumo = Object.entries(acoes)
            .map(([acao, count]) => `${count} ${acao}(s)`)
            .join(', ');

        if (!confirm(`Tem certeza que deseja aplicar as ações selecionadas?\n${resumo}`)) {
            return;
        }

        // Converter para formato esperado por processar_lote.php
        const agendamentosParaProcessar = [];
        Object.entries(selecoes).forEach(([chave, item]) => {
            // Se tem grupo_id, usar ele. Senão, usar id individual
            if (item.grupoId && item.grupoId.trim()) {
                agendamentosParaProcessar.push({ grupoId: item.grupoId, acao: item.acao });
            } else {
                agendamentosParaProcessar.push({ id: parseInt(item.id), acao: item.acao });
            }
        });

        console.log('📤 Enviando agendamentos para processar:', agendamentosParaProcessar);

        // Fazer UMA ÚNICA requisição com TODOS os agendamentos
        const formData = new FormData();
        formData.append('agendamentos', JSON.stringify(agendamentosParaProcessar));
        formData.append('csrf_token', document.querySelector('meta[name="csrf-token"]')?.content || '');

        fetch(`${BASE_URL}/scripts/processar_lote.php`, {
            method: 'POST',
            body: formData
        })
        .then(async res => {
            console.log('📥 Status HTTP:', res.status);
            let text = await res.text();
            console.log('📥 Resposta (primeiros 300 chars):', text.substring(0, 300));
            
            let data;
            try {
                data = JSON.parse(text);
            } catch (e) {
                console.error('❌ Erro ao fazer parse JSON:', e);
                alert('❌ Erro ao processar. Verifique o console.');
                return;
            }

            if (res.ok && data && data.sucesso) {
                const totalProcessados = data.resultados.filter(r => r.sucesso).length;
                const totalFalhas = data.resultados.filter(r => !r.sucesso).length;
                alert(`✓ ${totalProcessados} agendamento(s) processado(s) com sucesso!${totalFalhas > 0 ? `\n⚠️ ${totalFalhas} falharam.` : ''}`);
                location.reload();
            } else {
                console.error('❌ Erro na resposta:', data);
                alert(`❌ Erro ao processar. ${data?.erro || 'Verifique o console.'}`);
            }
        })
        .catch(err => {
            console.error('❌ Erro de rede:', err);
            alert('❌ Erro de conexão. Verifique o console.');
        });
    };

    // Bloquear accordion ao clicar nos botões
    // - Removemos temporariamente o atributo `data-bs-toggle` da <tr> para
    //   impedir que o Bootstrap Collapse seja acionado quando o usuário
    //   clica nos botões de seleção.
    // - Usamos 'mousedown' e 'touchstart' em capture para garantir que seja
    //   executado antes da lógica do Bootstrap.
    const disableRowToggle = (e) => {
        const btn = e.target.closest('.btn-selecao-acao');
        if (!btn) return;

        const tr = btn.closest('tr.accordion-toggle');
        if (!tr) return;

        // Guarda o valor atual e remove temporariamente
        if (tr.hasAttribute('data-bs-toggle')) {
            tr.setAttribute('data-bs-toggle-disabled', tr.getAttribute('data-bs-toggle'));
            tr.removeAttribute('data-bs-toggle');

            // Reabilita após 150ms (tempo suficiente para evitar toggle)
            setTimeout(() => {
                if (tr.hasAttribute('data-bs-toggle-disabled')) {
                    tr.setAttribute('data-bs-toggle', tr.getAttribute('data-bs-toggle-disabled'));
                    tr.removeAttribute('data-bs-toggle-disabled');
                }
            }, 150);
        }

        // Previne outros handlers (segurança) — em capture evita execução do accordion
        e.stopImmediatePropagation();
    };

    document.addEventListener('mousedown', disableRowToggle, true);
    document.addEventListener('touchstart', disableRowToggle, true);
    document.addEventListener('click', disableRowToggle, true);
});
</script>
</body>
</html>