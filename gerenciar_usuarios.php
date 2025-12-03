<?php
require_once __DIR__ . '/includes/session_sec.php';
require_once __DIR__ . '/includes/db_conexao.php';
require_once __DIR__ . '/includes/bib.php';

verificar_admin();
gerar_cabecalho('Gerenciar Usuários');

// Variáveis de ordenação e paginação
$sort_col = filter_input(INPUT_GET, 'sort', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'nome';
$sort_order = filter_input(INPUT_GET, 'order', FILTER_SANITIZE_SPECIAL_CHARS) ?? 'ASC';
$per_page = filter_input(INPUT_GET, 'per_page', FILTER_VALIDATE_INT) ?? 10;
$pagina_atual = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?? 1;
$busca = trim((string) (filter_input(INPUT_GET, 'busca', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''));

// Mapear colunas amigáveis
$sort_map = [
    'nome' => 'u.nome_completo',
    'tipo' => 'u.tipo_usuario',
    'email' => 'u.email',
    'data_criacao' => 'u.data_criacao'
];
$order_by_sql = ($sort_map[$sort_col] ?? 'u.nome_completo') . ' ' . (strtoupper($sort_order) === 'ASC' ? 'ASC' : 'DESC');

// Query para buscar todos os usuários
$sql = "
    SELECT 
        u.id, u.nome_completo, u.email, u.tipo_usuario, u.data_criacao, u.matricula,
        COUNT(DISTINCT a.id) as total_agendamentos
    FROM usuarios u
    LEFT JOIN agendamentos a ON u.id = a.id_usuario
    GROUP BY u.id
    ORDER BY $order_by_sql
";

$stmt = $pdo->prepare($sql);
$stmt->execute();
$usuarios_todos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Filtro de busca em PHP
if ($busca !== '') {
    $busca_lower = strtolower($busca);
    $usuarios_todos = array_filter($usuarios_todos, function($usuario) use ($busca_lower) {
        $matches_nome = stripos($usuario['nome_completo'], $busca_lower) !== false;
        $matches_email = stripos($usuario['email'], $busca_lower) !== false;
        $matches_matricula = stripos($usuario['matricula'] ?? '', $busca_lower) !== false;
        $matches_tipo = stripos($usuario['tipo_usuario'], $busca_lower) !== false;
        return $matches_nome || $matches_email || $matches_matricula || $matches_tipo;
    });
    // Reindexar array após filtro
    $usuarios_todos = array_values($usuarios_todos);
}

// Paginação
$total_usuarios = count($usuarios_todos);
$total_paginas = max(1, ceil($total_usuarios / $per_page));
$pagina_atual = min($pagina_atual, $total_paginas);
$offset = ($pagina_atual - 1) * $per_page;

// Pegar usuários para a página atual
$usuarios_pagina = array_slice($usuarios_todos, $offset, $per_page);

$base_url = get_base_url();
?>

<div class="container-fluid mt-4">
    <!-- Renderizar mensagens flash -->
    <?php render_flash(); ?>
    
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?php echo $base_url; ?>/painel_admin.php">Painel Admin</a></li>
            <li class="breadcrumb-item active">Gerenciar Usuários</li>
        </ol>
    </nav>

    <!-- Título da página -->
    <h2 class="mb-4"><i class="fas fa-users"></i> Gerenciar Usuários</h2>

    <!-- Card com tabela -->
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-list-ul"></i> 
                Usuários Cadastrados (<?php echo count($usuarios_todos); ?> total)
            </h5>
            <div class="d-flex gap-2 align-items-center">
                <select class="form-select form-select-sm" style="width: 150px;" id="per-page-select" onchange="mudarPerPage(this.value)">
                    <option value="5" <?php echo $per_page == 5 ? 'selected' : ''; ?>>5 por página</option>
                    <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10 por página</option>
                    <option value="20" <?php echo $per_page == 20 ? 'selected' : ''; ?>>20 por página</option>
                    <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50 por página</option>
                </select>
            </div>
        </div>

        <!-- Barra de busca e filtros -->
        <form method="GET" class="card-body border-bottom p-3 row g-2 align-items-end">
            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort_col, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="order" value="<?php echo htmlspecialchars($sort_order, ENT_QUOTES, 'UTF-8'); ?>">
            <input type="hidden" name="per_page" value="<?php echo $per_page; ?>">
            <input type="hidden" name="page" value="1">
            
            <div class="col-md-6">
                <input 
                    type="text" 
                    class="form-control" 
                    name="busca" 
                    placeholder="Buscar por nome, email, matrícula ou tipo..."
                    value="<?php echo htmlspecialchars($busca, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>
            <div class="col-md-3">
                <button type="submit" class="btn btn-acao w-100">
                    <i class="fas fa-search"></i> Buscar
                </button>
            </div>
            <?php if ($busca !== ''): ?>
            <div class="col-md-3">
                <a href="<?php echo $_SERVER['PHP_SELF']; ?>" class="btn btn-secondary w-100">
                    <i class="fas fa-times"></i> Limpar
                </a>
            </div>
            <?php endif; ?>
        </form>

        <!-- Tabela de usuários -->
        <?php if (!empty($usuarios_pagina)): ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th style="width: 50px;">Foto</th>
                        <th>
                            <a href="<?php echo construir_query_string(['sort' => 'nome', 'order' => $sort_col === 'nome' && $sort_order === 'ASC' ? 'DESC' : 'ASC']); ?>" class="text-decoration-none">
                                Nome <?php echo $sort_col === 'nome' ? ($sort_order === 'ASC' ? '▲' : '▼') : ''; ?>
                            </a>
                        </th>
                        <th>
                            <a href="<?php echo construir_query_string(['sort' => 'tipo', 'order' => $sort_col === 'tipo' && $sort_order === 'ASC' ? 'DESC' : 'ASC']); ?>" class="text-decoration-none">
                                Tipo <?php echo $sort_col === 'tipo' ? ($sort_order === 'ASC' ? '▲' : '▼') : ''; ?>
                            </a>
                        </th>
                        <th>Email</th>
                        <th>Matrícula</th>
                        <th>Agendamentos</th>
                        <th>
                            <a href="<?php echo construir_query_string(['sort' => 'data_criacao', 'order' => $sort_col === 'data_criacao' && $sort_order === 'ASC' ? 'DESC' : 'ASC']); ?>" class="text-decoration-none">
                                Cadastrado em <?php echo $sort_col === 'data_criacao' ? ($sort_order === 'ASC' ? '▲' : '▼') : ''; ?>
                            </a>
                        </th>
                        <th style="width: 150px;">Ações</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($usuarios_pagina as $usuario): ?>
                    <tr>
                        <!-- Foto de perfil -->
                        <td>
                            <?php
                            $avatar_file = __DIR__ . '/assets/uploads/avatars/' . $usuario['id'] . '.jpg';
                            if (file_exists($avatar_file)) {
                                echo '<img src="' . htmlspecialchars($base_url . '/assets/uploads/avatars/' . $usuario['id'] . '.jpg?t=' . time(), ENT_QUOTES, 'UTF-8') . '" alt="Avatar" class="rounded-circle" style="width: 40px; height: 40px; object-fit: cover;">';
                            } else {
                                $initials = strtoupper(substr($usuario['nome_completo'], 0, 1));
                                echo '<div class="avatar-initials" style="width: 40px; height: 40px; font-size: 0.85rem; background-color: #90EE90; color: white; display: flex; align-items: center; justify-content: center; border-radius: 50%; font-weight: bold;">' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</div>';
                            }
                            ?>
                        </td>
                        <!-- Nome -->
                        <td><strong><?php echo htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <!-- Tipo -->
                        <td>
                            <?php 
                            $tipo = htmlspecialchars($usuario['tipo_usuario'], ENT_QUOTES, 'UTF-8');
                            if ($tipo === 'admin') {
                                echo '<span class="badge bg-danger">Gestor</span>';
                            } else {
                                echo '<span class="badge bg-primary">Professor</span>';
                            }
                            ?>
                        </td>
                        <!-- Email -->
                        <td><?php echo htmlspecialchars($usuario['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <!-- Matrícula -->
                        <td>
                            <?php 
                            $matricula = htmlspecialchars($usuario['matricula'] ?? '—', ENT_QUOTES, 'UTF-8');
                            echo $matricula;
                            ?>
                        </td>
                        <!-- Total de agendamentos -->
                        <td>
                            <span class="badge bg-info"><?php echo $usuario['total_agendamentos']; ?></span>
                        </td>
                        <!-- Data de criação -->
                        <td>
                            <?php 
                            if ($usuario['data_criacao']) {
                                $data = new DateTime($usuario['data_criacao']);
                                echo htmlspecialchars($data->format('d/m/Y H:i'), ENT_QUOTES, 'UTF-8');
                            } else {
                                echo '—';
                            }
                            ?>
                        </td>
                        <!-- Ações -->
                        <td>
                            <div class="dropdown">
                                <button class="btn btn-outline-secondary shadow-sm dropdown-toggle" type="button" id="acaoGerenciarMenu<?php echo $usuario['id']; ?>" data-bs-toggle="dropdown" aria-expanded="false" title="Gerenciar">
                                    <i class="fas fa-cog"></i>
                                    <span class="visually-hidden">Gerenciar</span>
                                </button>
                                <ul class="dropdown-menu" aria-labelledby="acaoGerenciarMenu<?php echo $usuario['id']; ?>">
                                    <li><a class="dropdown-item" href="<?php echo $base_url; ?>/visualizar_usuario.php?id=<?php echo $usuario['id']; ?>">
                                        <i class="fas fa-eye"></i> Ver Detalhes
                                    </a></li>
                                    <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalAlterarSenha" onclick="abrirModalAlterarSenha(<?php echo $usuario['id']; ?>, '<?php echo htmlspecialchars(addslashes($usuario['nome_completo']), ENT_QUOTES, 'UTF-8'); ?>')">
                                        <i class="fas fa-key"></i> Alterar Senha
                                    </a></li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- Paginação -->
        <nav aria-label="Paginação" class="mt-3">
            <ul class="pagination justify-content-center mb-0">
                <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo construir_query_string(['page' => 1]); ?>">Primeira</a>
                </li>
                <li class="page-item <?php echo $pagina_atual == 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo construir_query_string(['page' => max(1, $pagina_atual - 1)]); ?>">Anterior</a>
                </li>

                <?php 
                $inicio = max(1, $pagina_atual - 2);
                $fim = min($total_paginas, $pagina_atual + 2);
                
                if ($inicio > 1) {
                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                }
                
                for ($i = $inicio; $i <= $fim; $i++):
                ?>
                <li class="page-item <?php echo $i == $pagina_atual ? 'active' : ''; ?>">
                    <a class="page-link" href="<?php echo construir_query_string(['page' => $i]); ?>"><?php echo $i; ?></a>
                </li>
                <?php endfor; ?>

                <?php if ($fim < $total_paginas): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo construir_query_string(['page' => min($total_paginas, $pagina_atual + 1)]); ?>">Próxima</a>
                </li>
                <li class="page-item <?php echo $pagina_atual == $total_paginas ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo construir_query_string(['page' => $total_paginas]); ?>">Última</a>
                </li>
            </ul>
        </nav>
        <div class="text-center text-muted small mt-2 pb-3">
            Página <?php echo $pagina_atual; ?> de <?php echo $total_paginas; ?>
        </div>

        <?php else: ?>
        <div class="card-body text-center text-muted py-5">
            <i class="fas fa-users fa-3x mb-3 opacity-50"></i>
            <p>Nenhum usuário encontrado<?php echo $busca !== '' ? ' com os critérios de busca.' : '.'; ?></p>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal para alterar senha -->
<div class="modal fade" id="modalAlterarSenha" tabindex="-1" aria-labelledby="modalAlterarSenhaLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalAlterarSenhaLabel">
                    <i class="fas fa-key"></i> Alterar Senha
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formAlterarSenha" method="POST" action="<?php echo $base_url; ?>/scripts/alterar_senha_admin.php">
                <div class="modal-body">
                    <input type="hidden" id="usuario_id" name="usuario_id" value="">
                    <div class="mb-3">
                        <label for="usuario_nome_display" class="form-label">Usuário</label>
                        <input type="text" class="form-control" id="usuario_nome_display" readonly>
                    </div>
                    <div class="mb-3">
                        <label for="nova_senha" class="form-label">Nova Senha <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="nova_senha" name="nova_senha" required minlength="8" placeholder="Mínimo 8 caracteres">
                        <small class="form-text text-muted">A senha deve ter no mínimo 8 caracteres.</small>
                    </div>
                    <div class="mb-3">
                        <label for="confirmar_senha" class="form-label">Confirmar Senha <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" id="confirmar_senha" name="confirmar_senha" required minlength="8" placeholder="Confirme a senha">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-save"></i> Alterar Senha
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function abrirModalAlterarSenha(usuarioId, nomeUsuario) {
    document.getElementById('usuario_id').value = usuarioId;
    document.getElementById('usuario_nome_display').value = nomeUsuario;
    document.getElementById('nova_senha').value = '';
    document.getElementById('confirmar_senha').value = '';
}

function mudarPerPage(valor) {
    window.location.href = '<?php echo $_SERVER['PHP_SELF']; ?>?per_page=' + valor + '&page=1';
}

// Validação de senha no formulário
document.getElementById('formAlterarSenha').addEventListener('submit', function(e) {
    const novaSenha = document.getElementById('nova_senha').value;
    const confirmarSenha = document.getElementById('confirmar_senha').value;
    
    if (novaSenha !== confirmarSenha) {
        e.preventDefault();
        alert('As senhas não coincidem!');
        return false;
    }
    
    if (novaSenha.length < 6) {
        e.preventDefault();
        alert('A senha deve ter no mínimo 6 caracteres!');
        return false;
    }
});
</script>

<?php
gerar_rodape();
?>
