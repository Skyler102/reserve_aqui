<?php
require_once __DIR__ . '/includes/session_sec.php';
require_once __DIR__ . '/includes/db_conexao.php';
require_once __DIR__ . '/includes/bib.php';

verificar_admin();

$base_url = get_base_url();

$usuario_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$usuario_id) {
    $_SESSION['flash'] = ['message' => 'Usuário inválido.', 'type' => 'danger'];
    header('Location: ' . $base_url . '/gerenciar_usuarios.php');
    exit;
}

// Buscar dados do usuário
$stmt = $pdo->prepare('
    SELECT 
        u.id, u.nome_completo, u.email, u.tipo_usuario, u.data_criacao, u.matricula,
        COUNT(DISTINCT a.id) as total_agendamentos
    FROM usuarios u
    LEFT JOIN agendamentos a ON u.id = a.id_usuario
    WHERE u.id = ?
    GROUP BY u.id
');
$stmt->execute([$usuario_id]);
$usuario = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$usuario) {
    $_SESSION['flash'] = ['message' => 'Usuário não encontrado.', 'type' => 'danger'];
    header('Location: ' . $base_url . '/gerenciar_usuarios.php');
    exit;
}

// Paginação de agendamentos
$per_page_agendamentos = filter_input(INPUT_GET, 'per_page_agendamentos', FILTER_VALIDATE_INT) ?? 10;
$pagina_agendamentos = filter_input(INPUT_GET, 'page_agendamentos', FILTER_VALIDATE_INT) ?? 1;
$busca_agendamentos = trim((string) (filter_input(INPUT_GET, 'busca_agendamentos', FILTER_SANITIZE_SPECIAL_CHARS) ?? ''));

// Buscar TODOS os agendamentos do usuário (sem LIMIT)
$stmt_agendamentos = $pdo->prepare('
    SELECT 
        a.id, a.motivo, a.status, a.data_hora_inicio, a.data_hora_fim, a.tipo_agendamento,
        r.nome AS recurso_nome,
        d.nome AS disciplina_nome,
        t.nome AS turma_nome
    FROM agendamentos a 
    JOIN recursos r ON a.id_recurso = r.id
    LEFT JOIN disciplinas d ON a.id_disciplina = d.id
    LEFT JOIN turmas t ON a.id_turma = t.id
    WHERE a.id_usuario = ?
    ORDER BY a.data_hora_inicio DESC
');
$stmt_agendamentos->execute([$usuario_id]);
$agendamentos_todos = $stmt_agendamentos->fetchAll(PDO::FETCH_ASSOC);

// Filtro de busca em PHP
if ($busca_agendamentos !== '') {
    $busca_lower = strtolower($busca_agendamentos);
    $agendamentos_todos = array_filter($agendamentos_todos, function($agendamento) use ($busca_lower) {
        $matches_recurso = stripos($agendamento['recurso_nome'], $busca_lower) !== false;
        $matches_disciplina = stripos($agendamento['disciplina_nome'] ?? '', $busca_lower) !== false;
        $matches_status = stripos($agendamento['status'], $busca_lower) !== false;
        return $matches_recurso || $matches_disciplina || $matches_status;
    });
    $agendamentos_todos = array_values($agendamentos_todos);
}

// Paginação
$total_agendamentos = count($agendamentos_todos);
$total_paginas_agendamentos = max(1, ceil($total_agendamentos / $per_page_agendamentos));
$pagina_agendamentos = min($pagina_agendamentos, $total_paginas_agendamentos);
$offset_agendamentos = ($pagina_agendamentos - 1) * $per_page_agendamentos;

// Pegar agendamentos para a página atual
$agendamentos = array_slice($agendamentos_todos, $offset_agendamentos, $per_page_agendamentos);

gerar_cabecalho('Detalhes do Usuário');
?>

<main id="conteudo-principal">

<main id="conteudo-principal" class="container-fluid mt-4">
    <!-- Renderizar mensagens flash -->
    <?php render_flash(); ?>
    
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?php echo $base_url; ?>/painel_admin.php">Painel Admin</a></li>
            <li class="breadcrumb-item"><a href="<?php echo $base_url; ?>/gerenciar_usuarios.php">Gerenciar Usuários</a></li>
            <li class="breadcrumb-item active"><?php echo htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8'); ?></li>
        </ol>
    </nav>

    <!-- Cabeçalho com informações principais -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card shadow-sm">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-auto">
                            <?php
                            $avatar_file = __DIR__ . '/assets/uploads/avatars/' . $usuario['id'] . '.jpg';
                            if (file_exists($avatar_file)) {
                                echo '<img src="' . htmlspecialchars($base_url . '/assets/uploads/avatars/' . $usuario['id'] . '.jpg?t=' . time(), ENT_QUOTES, 'UTF-8') . '" alt="Avatar" class="rounded-circle" style="width: 120px; height: 120px; object-fit: cover;">';
                            } else {
                                $initials = strtoupper(substr($usuario['nome_completo'], 0, 1));
                                echo '<div class="avatar-initials" style="width: 120px; height: 120px; font-size: 2rem; border-radius: 50%; background-color: #90EE90; color: white; display: flex; align-items: center; justify-content: center; font-weight: bold;">' . htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') . '</div>';
                            }
                            ?>
                        </div>
                        <div class="col">
                            <div class="d-flex justify-content-between align-items-start">
                                <div>
                                    <h3 class="mb-1"><?php echo htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8'); ?></h3>
                                    <p class="text-muted mb-2">
                                        <?php 
                                        if ($usuario['tipo_usuario'] === 'admin') {
                                            echo '<span class="badge bg-danger me-2">Gestor</span>';
                                        } else {
                                            echo '<span class="badge bg-primary me-2">Professor</span>';
                                        }
                                        ?>
                                        <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($usuario['email'], ENT_QUOTES, 'UTF-8'); ?>
                                    </p>
                                    <p class="text-muted">
                                        <i class="fas fa-id-badge"></i> Matrícula: <strong><?php echo htmlspecialchars($usuario['matricula'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></strong>
                                    </p>
                                    <p class="text-muted">
                                        <i class="fas fa-calendar"></i> Cadastrado em: <strong><?php echo date('d/m/Y H:i', strtotime($usuario['data_criacao'])); ?></strong>
                                    </p>
                                </div>
                                <!-- Dropdown menu de gerenciamento -->
                                <div class="dropdown">
                                    <button class="btn btn-outline-secondary shadow-sm dropdown-toggle" type="button" id="usuarioGerenciarMenu" data-bs-toggle="dropdown" aria-expanded="false" title="Gerenciar">
                                        <i class="fas fa-cog"></i>
                                        <span class="visually-hidden">Gerenciar</span>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="usuarioGerenciarMenu">
                                        <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalEditarNome">
                                            <i class="fas fa-edit"></i> Editar Nome
                                        </a></li>
                                        <li><a class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="#modalAlterarSenha">
                                            <i class="fas fa-key"></i> Alterar Senha
                                        </a></li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-danger" href="#" data-bs-toggle="modal" data-bs-target="#modalConfirmarDelecao">
                                            <i class="fas fa-trash"></i> Deletar Usuário
                                        </a></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Card de estatísticas -->
        <div class="col-md-4">
            <div class="card shadow-sm border-primary">
                <div class="card-body text-center">
                    <h5 class="card-title">Total de Agendamentos</h5>
                    <h1 class="text-primary mb-0"><?php echo $usuario['total_agendamentos']; ?></h1>
                    <p class="text-muted small mt-2">Reservas feitas por este usuário</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Seção de Agendamentos -->
    <div class="card shadow-sm">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0">
                <i class="fas fa-calendar-check"></i> 
                Agendamentos (<?php echo $total_agendamentos; ?> total)
            </h5>
            <div class="d-flex gap-2 align-items-center">
                <select class="form-select form-select-sm" style="width: 150px;" id="per-page-select" onchange="mudarPerPageAgendamentos(this.value)">
                    <option value="5" <?php echo $per_page_agendamentos == 5 ? 'selected' : ''; ?>>5 por página</option>
                    <option value="10" <?php echo $per_page_agendamentos == 10 ? 'selected' : ''; ?>>10 por página</option>
                    <option value="20" <?php echo $per_page_agendamentos == 20 ? 'selected' : ''; ?>>20 por página</option>
                </select>
            </div>
        </div>
        
        <!-- Barra de busca -->
        <form method="GET" class="card-body border-bottom p-3 row g-2 align-items-end">
            <input type="hidden" name="id" value="<?php echo $usuario_id; ?>">
            <input type="hidden" name="page_agendamentos" value="1">
            <input type="hidden" name="per_page_agendamentos" value="<?php echo $per_page_agendamentos; ?>">
            
            <div class="col-md-8">
                <input 
                    type="text" 
                    class="form-control" 
                    name="busca_agendamentos" 
                    placeholder="Buscar por recurso, disciplina ou status..."
                    value="<?php echo htmlspecialchars($busca_agendamentos, ENT_QUOTES, 'UTF-8'); ?>"
                >
            </div>
            <div class="col-md-2">
                <button type="submit" class="btn btn-acao w-100">
                    <i class="fas fa-search"></i> Buscar
                </button>
            </div>
            <?php if ($busca_agendamentos !== ''): ?>
            <div class="col-md-2">
                <a href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>" class="btn btn-secondary w-100">
                    <i class="fas fa-times"></i> Limpar
                </a>
            </div>
            <?php endif; ?>
        </form>
        
        <?php if (!empty($agendamentos)): ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Recurso</th>
                        <th>Disciplina</th>
                        <th>Turma</th>
                        <th>Data/Hora Início</th>
                        <th>Data/Hora Fim</th>
                        <th>Tipo</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($agendamentos as $agendamento): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($agendamento['recurso_nome'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($agendamento['disciplina_nome'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($agendamento['turma_nome'] ?? '—', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($agendamento['data_hora_inicio'])); ?></td>
                        <td><?php echo date('d/m/Y H:i', strtotime($agendamento['data_hora_fim'])); ?></td>
                        <td>
                            <?php 
                            $tipo = htmlspecialchars($agendamento['tipo_agendamento'], ENT_QUOTES, 'UTF-8');
                            if ($tipo === 'fixo') {
                                echo '<span class="badge bg-info">Fixo</span>';
                            } else {
                                echo '<span class="badge bg-secondary">Único</span>';
                            }
                            ?>
                        </td>
                        <td>
                            <?php 
                            $status = htmlspecialchars($agendamento['status'], ENT_QUOTES, 'UTF-8');
                            if ($status === 'aprovado') {
                                echo '<span class="badge bg-success">Aprovado</span>';
                            } elseif ($status === 'pendente') {
                                echo '<span class="badge bg-warning text-dark">Pendente</span>';
                            } else {
                                echo '<span class="badge bg-danger">Recusado</span>';
                            }
                            ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <!-- Paginação -->
        <nav aria-label="Paginação" class="mt-3">
            <ul class="pagination justify-content-center mb-0">
                <li class="page-item <?php echo $pagina_agendamentos == 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>&page_agendamentos=1&per_page_agendamentos=<?php echo $per_page_agendamentos; ?>&busca_agendamentos=<?php echo urlencode($busca_agendamentos); ?>">Primeira</a>
                </li>
                <li class="page-item <?php echo $pagina_agendamentos == 1 ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>&page_agendamentos=<?php echo max(1, $pagina_agendamentos - 1); ?>&per_page_agendamentos=<?php echo $per_page_agendamentos; ?>&busca_agendamentos=<?php echo urlencode($busca_agendamentos); ?>">Anterior</a>
                </li>

                <?php 
                $inicio = max(1, $pagina_agendamentos - 2);
                $fim = min($total_paginas_agendamentos, $pagina_agendamentos + 2);
                
                if ($inicio > 1) {
                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                }
                
                for ($i = $inicio; $i <= $fim; $i++):
                ?>
                <li class="page-item <?php echo $i == $pagina_agendamentos ? 'active' : ''; ?>">
                    <a class="page-link" href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>&page_agendamentos=<?php echo $i; ?>&per_page_agendamentos=<?php echo $per_page_agendamentos; ?>&busca_agendamentos=<?php echo urlencode($busca_agendamentos); ?>"><?php echo $i; ?></a>
                </li>
                <?php endfor; ?>

                <?php if ($fim < $total_paginas_agendamentos): ?>
                    <li class="page-item disabled"><span class="page-link">...</span></li>
                <?php endif; ?>

                <li class="page-item <?php echo $pagina_agendamentos == $total_paginas_agendamentos ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>&page_agendamentos=<?php echo min($total_paginas_agendamentos, $pagina_agendamentos + 1); ?>&per_page_agendamentos=<?php echo $per_page_agendamentos; ?>&busca_agendamentos=<?php echo urlencode($busca_agendamentos); ?>">Próxima</a>
                </li>
                <li class="page-item <?php echo $pagina_agendamentos == $total_paginas_agendamentos ? 'disabled' : ''; ?>">
                    <a class="page-link" href="<?php echo $_SERVER['PHP_SELF']; ?>?id=<?php echo $usuario_id; ?>&page_agendamentos=<?php echo $total_paginas_agendamentos; ?>&per_page_agendamentos=<?php echo $per_page_agendamentos; ?>&busca_agendamentos=<?php echo urlencode($busca_agendamentos); ?>">Última</a>
                </li>
            </ul>
        </nav>
        <div class="text-center text-muted small mt-2 pb-3">
            Página <?php echo $pagina_agendamentos; ?> de <?php echo $total_paginas_agendamentos; ?>
        </div>
        
        <?php else: ?>
        <div class="card-body text-center text-muted py-5">
            <i class="fas fa-calendar-times fa-3x mb-3 opacity-50"></i>
            <p>Este usuário ainda não tem agendamentos<?php echo $busca_agendamentos !== '' ? ' com os critérios de busca.' : '.'; ?></p>
        </div>
        <?php endif; ?>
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
                    <input type="hidden" name="usuario_id" value="<?php echo $usuario['id']; ?>">
                    <div class="mb-3">
                        <label for="usuario_nome_display" class="form-label">Usuário</label>
                        <input type="text" class="form-control" id="usuario_nome_display" value="<?php echo htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8'); ?>" readonly>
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

<!-- Modal para editar nome do usuário -->
<div class="modal fade" id="modalEditarNome" tabindex="-1" aria-labelledby="modalEditarNomeLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalEditarNomeLabel">
                    <i class="fas fa-edit"></i> Editar Nome
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="formEditarNome">
                <div class="modal-body">
                    <input type="hidden" id="usuario_id_edit" name="usuario_id" value="<?php echo $usuario['id']; ?>">
                    <div class="mb-3">
                        <label for="novo_nome" class="form-label">Novo Nome <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="novo_nome" name="novo_nome" value="<?php echo htmlspecialchars($usuario['nome_completo'], ENT_QUOTES, 'UTF-8'); ?>" required minlength="3">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save"></i> Salvar
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal para confirmar deleção do usuário -->
<div class="modal fade" id="modalConfirmarDelecao" tabindex="-1" aria-labelledby="modalConfirmarDelecaoLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title" id="modalConfirmarDelecaoLabel">
                    <i class="fas fa-exclamation-triangle"></i> Deletar Usuário
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Tem certeza que deseja deletar este usuário?</p>
                <div class="alert alert-warning" role="alert">
                    <i class="fas fa-warning"></i> <strong>Atenção:</strong> Esta ação é irreversível!
                    <ul class="mb-0 mt-2">
                        <li>Todos os agendamentos do usuário serão deletados</li>
                        <li>O avatar do usuário será removido</li>
                        <li>O usuário não poderá mais fazer login</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" onclick="deletarUsuario(<?php echo $usuario['id']; ?>)">
                    <i class="fas fa-trash"></i> Deletar Usuário
                </button>
            </div>
        </div>
    </div>
</div>

<script>
// Editar nome do usuário
document.getElementById('formEditarNome').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const usuario_id = document.getElementById('usuario_id_edit').value;
    const novo_nome = document.getElementById('novo_nome').value;
    
    const formData = new FormData();
    formData.append('usuario_id', usuario_id);
    formData.append('novo_nome', novo_nome);
    
    fetch('<?php echo $base_url; ?>/scripts/editar_nome_usuario.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Nome atualizado com sucesso!');
            location.reload();
        } else {
            alert('Erro: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Erro:', error);
        alert('Erro ao atualizar nome!');
    });
});

// Deletar usuário
function deletarUsuario(usuarioId) {
    const formData = new FormData();
    formData.append('usuario_id', usuarioId);
    
    fetch('<?php echo $base_url; ?>/scripts/deletar_usuario.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            alert('Usuário deletado com sucesso!');
            window.location.href = '<?php echo $base_url; ?>/gerenciar_usuarios.php';
        } else {
            alert('Erro: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Erro:', error);
        alert('Erro ao deletar usuário!');
    });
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

function mudarPerPageAgendamentos(valor) {
    const url = new URL(window.location);
    url.searchParams.set('per_page_agendamentos', valor);
    url.searchParams.set('page_agendamentos', '1');
    window.location.href = url.toString();
}
</script>
</main>

<?php gerar_rodape(); ?>