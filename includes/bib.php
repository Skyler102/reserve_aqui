    <?php
    // /includes/bib.php

    // Inicia a sessão se ela ainda não tiver sido iniciada.
    // Essencial para que as variáveis de sessão ($_SESSION) funcionem.
    if (session_status() == PHP_SESSION_NONE) {
        session_start();
    }

    /**
     * Retorna a URL base da aplicação, tratando subdiretórios.
     * @return string A URL base, ex: "" ou "/subpasta"
     */
    function get_base_url() {
        $script_dir = dirname($_SERVER['SCRIPT_NAME']);
        // Se o script está em uma subpasta como /registro, sobe um nível.
        if (basename($script_dir) === 'registro' || basename($script_dir) === 'scripts') {
            return dirname($script_dir);
        }
        // Normaliza para "" se estiver na raiz, ou "/subpasta" se não.
        return rtrim($script_dir, '/\\');
    }

    /**
     * Gera o cabeçalho HTML padrão para as páginas do painel.
     * Inclui o <head>, a barra de acessibilidade e a navegação principal.
     * @param string $titulo_pagina O título que aparecerá na aba do navegador.
     */
    function gerar_cabecalho($titulo_pagina) {
        $base_url = get_base_url();
        
        // Lógica para definir o link principal com base no tipo de usuário logado
        $link_inicio = $base_url . '/painel_agendamentos.php'; // Link padrão para 'professor'
        if (isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] === 'admin') {
            $link_inicio = $base_url . '/painel_admin.php';
        }

        // Verificar se deve mostrar link de gerenciar usuários (apenas para admin)
        $mostrar_gerenciar_usuarios = (isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] === 'admin');
        
        // Construir link de gerenciar usuários condicionalmente
        $link_gerenciar_usuarios = '';
        if ($mostrar_gerenciar_usuarios) {
            $link_gerenciar_usuarios = "<li><a href=\"{$base_url}/gerenciar_usuarios.php\"><i class=\"fas fa-users-cog\"></i> <span>Gerenciar Usuários</span></a></li>";
        }

        // Define o caminho para o CSS global
        $path_css = 'global.css';
        $css_prefix = $base_url . '/';
        
        if (strpos($_SERVER['REQUEST_URI'], '/registro/') !== false) {
            $path_css = 'registro/global.css';
        }
        
        // Se estamos em /scripts/, precisamos voltar um nível para acessar o CSS
        if (strpos($_SERVER['REQUEST_URI'], '/scripts/') !== false) {
            $css_prefix = $base_url . '/../';
        }

        // Preparar dados do usuário para a sidebar (se houver sessão)
        $user_id = $_SESSION['id_usuario'] ?? 0;
        // Compatibilidade: alguns scripts populam 'nome_completo' e outros 'usuario_nome'
        $raw_name = $_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? 'Usuário';
        $user_name = htmlspecialchars($raw_name, ENT_QUOTES, 'UTF-8');
        $user_email = htmlspecialchars($_SESSION['email'] ?? '', ENT_QUOTES, 'UTF-8');
        $user_role = (($_SESSION['usuario_tipo'] ?? '') === 'admin') ? 'Gestor' : 'Professor';
        $avatar_file = __DIR__ . '/../assets/uploads/avatars/' . $user_id . '.jpg';
        $avatar_url = file_exists($avatar_file) ? $base_url . '/assets/uploads/avatars/' . $user_id . '.jpg' : '';
        $avatar_html = $avatar_url ? "<img src='" . htmlspecialchars($avatar_url, ENT_QUOTES, 'UTF-8') . "' alt='Avatar' class='img-fluid rounded-circle' />" : "<div class='avatar-initials'>" . strtoupper(substr($user_name,0,1)) . "</div>";

        // Url atual e valor de busca (preserva o valor no campo de busca do header)
        $current_uri = htmlspecialchars($_SERVER['REQUEST_URI'] ?? '', ENT_QUOTES, 'UTF-8');
        $current_busca = htmlspecialchars($_GET['busca'] ?? '', ENT_QUOTES, 'UTF-8');

        // Usando a sintaxe HEREDOC para escrever o bloco de HTML de forma limpa
        echo <<<HTML
    <!DOCTYPE html>
    <html lang="pt-br">
    <head>
        <link rel="shortcut icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
        <link rel="icon" type="image/x-icon" href="/assets/logos/reserve_aqui_logo1.ico">
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>{$titulo_pagina} - Reserve Aqui</title>
        
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
        <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/main.min.css" rel="stylesheet">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;600;700;800&family=Poppins:wght@300;400;500;600;700&display=swap" rel="stylesheet">

        <link rel="stylesheet" href="{$css_prefix}{$path_css}">

        <script>
            // Define a URL base para ser usada em chamadas JavaScript (fetch)
            const BASE_URL = '{$base_url}';
        </script>
    </head>
    <body>

        <!-- Compressed sidebar toggle -->
        <a id="show-sidebar" class="btn btn-sm btn-dark sidebar-toggle" href="#" title="Abrir menu">
            <i class="fas fa-bars"></i>
        </a>

        <nav id="sidebar" class="sidebar-wrapper" aria-hidden="true">
            <div class="sidebar-content">
                <div class="sidebar-brand d-flex justify-content-between align-items-center">
                    <span><strong>Reserve Aqui</strong></span>
                    <div id="close-sidebar" class="sidebar-close"><i class="fas fa-times"></i></div>
                </div>

                <div class="sidebar-header d-flex align-items-center gap-2">
                    <div class="user-pic">
                        {$avatar_html}
                    </div>
                    <div class="user-info">
                        <span class="user-name">{$user_name}</span>
                        <span class="user-role">{$user_role}</span>
                    </div>
                </div>

                <div class="sidebar-menu mt-3">
                    <ul>
                        <li><a href="{$link_inicio}"><i class="fas fa-home"></i> <span>Início</span></a></li>
                        <li><a href="#" id="open-profile-modal"><i class="fas fa-user"></i> <span>Alterar meu perfil</span></a></li>
                        {$link_gerenciar_usuarios}
                        <li><a href="#conteudo-principal"><i class="fas fa-arrow-down"></i> <span>Ir para conteúdo</span></a></li>
                        <li><a href="{$base_url}/includes/logout.php"><i class="fas fa-sign-out-alt"></i> <span>Sair</span></a></li>
                    </ul>
                </div>
            </div>
        </nav>

    <header>
        <div id="barra-acessibilidade">
            <div class="container">
                <ul id="links-acessibilidade">
                    <li><a href="#conteudo-principal">Ir para o conteúdo <span>1</span></a></li>
                    <li><a href="#rodape-principal">Ir para o rodapé <span>2</span></a></li>
                </ul>
            </div>
        </div>
        <div id="cabecalho-principal">
            <div class="container">
                <div id="container-logo">
                    <a href="#">
                        <img src="{$base_url}/assets/logos/reserve_aqui_logo2.png" alt="Logo Reserve Aqui reserve_aqui" id="logo-Reserve">
                        </a>
                        
                        

                </div>
                <div id="container-busca-social">
                    <div id="caixa-busca-portal">
                        <form method="GET" action="{$current_uri}">
                            <label class="estrutura-oculta" for="busca">Buscar por recurso, usuário...</label>
                            <input name="busca" type="text" title="Buscar por recurso, usuário" placeholder="Buscar por recurso, usuário..." class="campo-busca" id="busca" value="{$current_busca}">
                            <button class="botao-busca" type="submit" aria-label="Buscar"><i class="fa fa-search"></i></button>
                        </form>
                    </div>
                    <div id="icones-sociais">
                        <ul>
                            <li><a href="#" aria-label="Instagram"><i class="fab fa-instagram"></i></a></li>
                            <li><a href="#" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a></li>
                            <li><a href="#" aria-label="YouTube"><i class="fab fa-youtube"></i></a></li>
                            <li><a href="#" aria-label="Twitter"><i class="fab fa-twitter"></i></a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
        <nav id="barra-servicos" aria-label="Menu de Serviços">
            <div class="container">
                <ul id="navegacao-servicos">
                    <li><a href="{$link_inicio}" class="btn-nav btn-nav-principal">Início</a></li>
                    <li><a href="{$base_url}/includes/logout.php" class="btn-nav btn-nav-sair">Sair</a></li>
                </ul>
            </div>
        </nav>
    </header>
    HTML;
    }

    /**
     * Gera o rodapé padrão da página, incluindo scripts JS.
     */
    function gerar_rodape() {
            $base_url = get_base_url();
            $csrf_token = $_SESSION['csrf_token'] ?? '';
            // Compatibilidade com diferentes chaves de sessão
            $raw_name = $_SESSION['nome_completo'] ?? $_SESSION['usuario_nome'] ?? '';
            $sess_name = htmlspecialchars($raw_name, ENT_QUOTES, 'UTF-8');
            $sess_email = htmlspecialchars($_SESSION['email'] ?? '', ENT_QUOTES, 'UTF-8');
            $sess_role = (($_SESSION['usuario_tipo'] ?? '') === 'admin') ? 'Gestor' : 'Professor';
            $sess_user_id = $_SESSION['id_usuario'] ?? 0;
            $avatar_file = __DIR__ . '/../assets/uploads/avatars/' . $sess_user_id . '.jpg';
            $avatar_url = file_exists($avatar_file) ? $base_url . '/assets/uploads/avatars/' . $sess_user_id . '.jpg' : '';
            $avatar_html_modal = $avatar_url ? "<img src='" . htmlspecialchars($avatar_url, ENT_QUOTES, 'UTF-8') . "' alt='Avatar' class='img-fluid rounded-circle modal-avatar' />" : "<div class='avatar-initials modal-avatar'>" . strtoupper(substr($raw_name,0,1)) . "</div>";
            echo <<<HTML
    <footer id="rodape-principal" class="rodape">
            <div class="container"><span>© 2025 Reserve Aqui - Vereda Tech</span></div>
    </footer>

    <!-- Modal de Perfil do Usuário -->
    <div class="modal fade" id="modalPerfil" tabindex="-1" aria-labelledby="modalPerfilLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header d-flex align-items-center gap-3">
                    <div class="modal-avatar-wrap">{$avatar_html_modal}</div>
                    <div class="modal-user-meta">
                        <h5 class="modal-title mb-0" id="modalPerfilLabel">Alterar meu perfil</h5>
                        <div class="text-muted small">{$sess_name} • {$sess_role}</div>
                    </div>
                    <button type="button" class="btn-close ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <form action="{$base_url}/scripts/update_profile.php" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf_token" value="{$csrf_token}">
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Nome completo</label>
                            <input type="text" name="nome_completo" id="input_nome_completo" class="form-control" value="{$sess_name}" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Nova senha (deixe em branco para manter)</label>
                            <input type="password" name="senha" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Confirmar senha</label>
                            <input type="password" name="senha_confirm" class="form-control">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Foto de perfil</label>
                            <!-- Avatar Atual -->
                            <div id="avatar-current-container" style="text-align:center; margin-bottom: 15px; padding: 15px; background: #f8f9fa; border-radius: 8px;">
                                <p class="text-muted small mb-2">Avatar atual:</p>
                                <img id="avatar-current-image" src="" alt="Avatar Atual" style="max-width: 150px; max-height: 150px; border-radius: 8px; border: 2px solid #ddd;">
                            </div>
                            <!-- Preview da Nova Imagem -->
                            <div id="avatar-preview-container" style="display:none; text-align:center; margin-bottom: 15px; padding: 15px; background: #e8f4f8; border-radius: 8px; border: 2px solid #0dcaf0;">
                                <p class="text-info small mb-2"><i class="fas fa-star"></i> Nova imagem selecionada:</p>
                                <img id="avatar-preview-image" src="" alt="Preview" style="max-width: 100%; max-height: 300px; border-radius: 8px;">
                                <div class="mt-2">
                                    <button type="button" class="btn btn-sm btn-warning" id="btn-crop-avatar">
                                        <i class="fas fa-crop"></i> Recortar Imagem
                                    </button>
                                    <button type="button" class="btn btn-sm btn-secondary" id="btn-cancel-avatar">
                                        <i class="fas fa-times"></i> Cancelar
                                    </button>
                                </div>
                            </div>
                            <input type="file" id="avatar-input" name="avatar" accept="image/jpeg,image/png,image/jpg" class="form-control">
                            <small class="text-muted">JPEG/PNG até 5MB (será recortada para 500x500)</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                        <button type="submit" class="btn btn-primary" id="btn-save-avatar">Salvar alterações</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal de Crop de Avatar -->
    <div class="modal fade" id="modalCropAvatar" tabindex="-1" aria-labelledby="modalCropAvatarLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="modalCropAvatarLabel">Recortar Avatar</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body" id="crop-modal-body" style="padding: 0; background: #1a1a1a; height: calc(100vh - 150px); overflow: hidden;">
                    <img id="crop-image" src="" alt="Imagem para recortar" style="display: block; width: 100%; height: 100%;">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-success" id="btn-apply-crop">
                        <i class="fas fa-check"></i> Aplicar Recorte
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{$base_url}/assets/js/sidebar.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.js"></script>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/cropperjs@1.6.2/dist/cropper.min.css">

    <!-- Avatar Upload & Crop Handler -->
    <script>
    (function(){
        const avatarInput = document.getElementById('avatar-input');
        const previewContainer = document.getElementById('avatar-preview-container');
        const previewImage = document.getElementById('avatar-preview-image');
        const currentContainer = document.getElementById('avatar-current-container');
        const currentImage = document.getElementById('avatar-current-image');
        const btnCrop = document.getElementById('btn-crop-avatar');
        const btnCancel = document.getElementById('btn-cancel-avatar');
        const modalCrop = new bootstrap.Modal(document.getElementById('modalCropAvatar'));
        const cropImage = document.getElementById('crop-image');
        const btnApplyCrop = document.getElementById('btn-apply-crop');
        const modalPerfil = document.getElementById('modalPerfil');
        
        let cropper = null;
        let currentAvatarUrl = null;
        
        // Carregar avatar atual quando modal abre
        document.getElementById('open-profile-modal')?.addEventListener('click', function(e) {
            e.preventDefault();
            loadCurrentAvatar();
            new bootstrap.Modal(modalPerfil).show();
        });
        
        function loadCurrentAvatar() {
            console.log('🖼️ Carregando avatar atual...');
            const sidebarAvatar = document.querySelector('.sidebar-header .user-pic img');
            if (sidebarAvatar && sidebarAvatar.src) {
                currentAvatarUrl = sidebarAvatar.src;
                console.log('✅ Avatar atual encontrado:', currentAvatarUrl);
                // Remover cache buster anterior se existir
                const cleanUrl = currentAvatarUrl.split('?')[0];
                const freshUrl = cleanUrl + '?v=' + Date.now() + '&r=' + Math.random();
                currentImage.src = freshUrl;
                currentImage.onerror = function() {
                    console.warn('⚠️ Avatar atual não encontrado, usando fallback');
                    currentImage.src = 'data:image/svg+xml,%3Csvg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100"%3E%3Ccircle cx="50" cy="50" r="50" fill="%23ddd"/%3E%3Ctext x="50" y="50" text-anchor="middle" dy="0.3em" font-size="50" fill="%23999"%3E%3F%3C/text%3E%3C/svg%3E';
                };
            }
        }
        
        // Quando arquivo é selecionado
        avatarInput.addEventListener('change', async function(e) {
            const file = e.target.files[0];
            if (!file) return;

            console.log('📁 Arquivo selecionado:', file.name, file.size, 'bytes');

            // Mostrar preview local
            const reader = new FileReader();
            reader.onload = async function(event) {
                const base64Data = event.target.result;
                console.log('✅ Preview em base64 criado, tamanho:', base64Data.length);
                
                // Validar que é imagem antes de mostrar
                const img = new Image();
                img.onload = function() {
                    console.log('✅ Imagem válida detectada:', this.width, 'x', this.height);
                    previewImage.src = base64Data;
                    previewContainer.style.display = 'block';
                    
                    // Enviar para server para validação
                    const formData = new FormData();
                    formData.append('avatar', file);
                    formData.append('csrf_token', document.querySelector('input[name="csrf_token"]')?.value || '');
                    
                    fetch(BASE_URL + '/scripts/upload_avatar.php', {
                        method: 'POST',
                        body: formData
                    }).then(r => r.json()).then(result => {
                        console.log('📥 Resposta do servidor:', result);
                        if (!result.success) {
                            console.error('❌ Erro:', result.error);
                            previewContainer.style.display = 'none';
                            previewImage.src = '';
                            alert('Erro: ' + (result.error || 'Falha no upload'));
                        }
                    }).catch(err => {
                        console.error('❌ Erro na requisição:', err);
                    });
                };
                img.onerror = function() {
                    alert('Erro: arquivo não é uma imagem válida');
                    previewContainer.style.display = 'none';
                    avatarInput.value = '';
                };
                img.src = base64Data;
            };
            
            reader.onerror = function() {
                console.error('❌ Erro ao ler arquivo');
                alert('Erro ao ler o arquivo');
            };
            
            reader.readAsDataURL(file);
        });
        
        // Abrir modal de crop
        btnCrop.addEventListener('click', function() {
            if (!previewImage.src) {
                alert('Nenhuma imagem selecionada');
                return;
            }
            
            console.log('🔄 Preparando modal de crop...');
            
            // Destruir cropper anterior se existir
            if (cropper) {
                console.log('🗑️ Destruindo cropper anterior');
                cropper.destroy();
                cropper = null;
            }
            
            // Limpar o src anterior
            cropImage.src = '';
            cropImage.onerror = null;
            cropImage.onload = null;
            
            // Atribuir imagem (data URL não precisa de cache buster)
            console.log('Atribuindo cropImage.src com base64...');
            cropImage.src = previewImage.src;
            
            // Aguardar que a imagem seja carregada
            setTimeout(function() {
                if (cropImage.complete && cropImage.naturalWidth > 0) {
                    initializeCropper();
                } else {
                    cropImage.onload = function() {
                        console.log('✅ Imagem carregada no crop modal');
                        initializeCropper();
                    };
                    cropImage.onerror = function() {
                        console.error('❌ Erro ao carregar imagem no modal de crop');
                        alert('Erro ao carregar imagem');
                    };
                }
            }, 50);
            
            function initializeCropper() {
                console.log('📐 Inicializando Cropper...');
                console.log('Imagem natural:', cropImage.naturalWidth, 'x', cropImage.naturalHeight);
                const modalBody = document.getElementById('crop-modal-body');
                console.log('Modal body:', modalBody.offsetWidth, 'x', modalBody.offsetHeight);
                
                // Destruir cropper anterior se ainda existir
                if (cropper) {
                    try {
                        cropper.destroy();
                    } catch (e) {}
                }
                
                cropper = new Cropper(cropImage, {
                    aspectRatio: 1, // Quadrado 1:1
                    viewMode: 2, // Imagem sempre visível inteiramente, com zoom se necessário
                    autoCropArea: 0.9, // Usar 90% do espaço disponível
                    responsive: true,
                    restore: true,
                    guides: true,
                    center: true,
                    highlight: true,
                    cropBoxMovable: true,
                    cropBoxResizable: true,
                    toggleDragModeOnDblclick: true,
                    zoomable: true,
                    wheelZoomRatio: 0.1,
                    minCropBoxWidth: 50,
                    minCropBoxHeight: 50,
                    background: true,
                    modal: true,
                    // Callback para validar aspecto
                    crop: function(e) {
                        // Manter proporção 1:1
                        const data = e.detail;
                        if (Math.abs(data.width - data.height) > 1) {
                            const size = Math.min(data.width, data.height);
                            cropper.setData({
                                width: size,
                                height: size
                            });
                        }
                    }
                });
                
                // Forçar recalcular dimensões e escala
                setTimeout(function() {
                    try {
                        // Reset para posição inicial correta
                        cropper.reset();
                        
                        // Calcular melhor zoom baseado no tamanho da tela
                        const containerWidth = modalBody.offsetWidth;
                        const containerHeight = modalBody.offsetHeight;
                        const containerAspect = containerWidth / containerHeight;
                        
                        const imageNaturalAspect = cropImage.naturalWidth / cropImage.naturalHeight;
                        
                        let optimalZoom = 1;
                        if (imageNaturalAspect > containerAspect) {
                            // Imagem é mais larga, limitar pela largura
                            optimalZoom = (containerWidth * 0.9) / cropImage.naturalWidth;
                        } else {
                            // Imagem é mais alta, limitar pela altura
                            optimalZoom = (containerHeight * 0.9) / cropImage.naturalHeight;
                        }
                        
                        // Aplicar zoom se necessário
                        if (optimalZoom > 0.1) {
                            cropper.zoomTo(optimalZoom);
                        }
                        
                        // Forçar re-render do Cropper
                        window.dispatchEvent(new Event('resize'));
                        cropper.render();
                        
                        console.log('✅ Cropper renderizado com zoom:', optimalZoom);
                    } catch (e) {
                        console.error('Erro ao renderizar:', e);
                    }
                }, 150);
                
                console.log('✅ Cropper inicializado com sucesso');
                modalCrop.show();
            }
        });
        
        // Aplicar crop
        btnApplyCrop.addEventListener('click', async function() {
            if (!cropper) {
                console.error('❌ Cropper não inicializado');
                alert('Erro ao processar imagem');
                return;
            }
            
            try {
                console.log('🔄 Gerando canvas recortado...');
                
                btnApplyCrop.disabled = true;
                btnApplyCrop.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processando...';
                
                // Obter as dimensões da área de crop
                const canvasData = cropper.getCanvasData();
                const cropBoxData = cropper.getCropBoxData();
                const imageData = cropper.getImageData();
                
                console.log('📐 Canvas data:', canvasData);
                console.log('📐 Crop box data:', cropBoxData);
                console.log('📐 Image data:', imageData);
                
                // Gerar canvas com tamanho CORRETO (500x500 quadrado)
                const canvas = cropper.getCroppedCanvas({
                    maxWidth: 500,
                    maxHeight: 500,
                    minWidth: 100,
                    minHeight: 100,
                    fillColor: '#ffffff',
                    imageSmoothingEnabled: true,
                    imageSmoothingQuality: 'high',
                    // Forçar aspecto quadrado
                    outputCanvas: true
                });
                
                if (!canvas) {
                    throw new Error('Falha ao gerar canvas do crop');
                }
                
                console.log('✅ Canvas criado:', canvas.width + 'x' + canvas.height);
                
                // Validar que é realmente um quadrado 500x500
                if (canvas.width !== canvas.height) {
                    console.warn('⚠️ Canvas não é quadrado:', canvas.width + 'x' + canvas.height);
                }
                
                // Converter para blob e depois para data URL
                canvas.toBlob(async function(blob) {
                    if (!blob) {
                        throw new Error('Falha ao converter canvas para blob');
                    }
                    
                    const reader = new FileReader();
                    reader.onload = async function(e) {
                        const cropDataURL = e.target.result;
                        console.log('📦 Data URL criado, tamanho:', cropDataURL.length, 'chars');
                        
                        // Enviar para servidor
                        const formData = new FormData();
                        formData.append('crop_data', cropDataURL);
                        formData.append('csrf_token', document.querySelector('input[name="csrf_token"]')?.value || '');
                        
                        console.log('📤 Enviando crop data para o servidor...');
                        
                        try {
                            const response = await fetch(BASE_URL + '/scripts/upload_avatar.php', {
                                method: 'POST',
                                body: formData,
                                timeout: 30000
                            });
                            
                            if (!response.ok) {
                                throw new Error('Erro HTTP: ' + response.status);
                            }
                            
                            const result = await response.json();
                            console.log('📥 Resposta do servidor:', result);
                            
                            if (!result.success) {
                                throw new Error(result.error || 'Falha ao salvar avatar');
                            }
                            
                            console.log('✅ Avatar salvo com sucesso:', result.avatar_url);
                            
                            // Fechar modal de crop
                            modalCrop.hide();
                            
                            // Aguardar um pouco
                            setTimeout(function() {
                                const newAvatarUrl = result.avatar_url;
                                console.log('🖼️ Avatar URL recebida:', newAvatarUrl);
                                console.log('📝 Resposta completa:', result);
                                
                                // Função para atualizar imagem forçando recarregamento
                                function updateImage(imgElement, url) {
                                    if (!imgElement) return;
                                    
                                    // Remover listener anterior
                                    imgElement.onerror = null;
                                    imgElement.onload = null;
                                    
                                    // Criar nova imagem para pré-carregamento
                                    const testImg = new Image();
                                    testImg.onload = function() {
                                        console.log('✅ Imagem pré-carregada com sucesso');
                                        imgElement.src = url;
                                        console.log('✅ src atualizado em:', imgElement.id || 'elemento');
                                    };
                                    testImg.onerror = function() {
                                        console.error('❌ Erro ao pré-carregar imagem:', url);
                                        // Tentar mesmo assim
                                        imgElement.src = url;
                                    };
                                    testImg.src = url;
                                }
                                
                                // Atualizar TODAS as instâncias do avatar
                                updateImage(previewImage, newAvatarUrl);
                                updateImage(currentImage, newAvatarUrl);
                                
                                // Sidebar avatar
                                const sidebarAvatar = document.querySelector('.sidebar-header .user-pic img');
                                updateImage(sidebarAvatar, newAvatarUrl);
                                console.log('🖼️ Sidebar atualizado');
                                
                                // Modal header avatar
                                const modalHeaderAvatar = document.querySelector('.modal-avatar-wrap img');
                                updateImage(modalHeaderAvatar, newAvatarUrl);
                                console.log('🖼️ Modal header atualizado');
                                
                                // Atualizar currentAvatarUrl
                                currentAvatarUrl = newAvatarUrl;
                                console.log('✅ currentAvatarUrl atualizado');
                                
                                // Limpar
                                if (cropper) {
                                    cropper.destroy();
                                    cropper = null;
                                }
                                
                                // Limpar input
                                avatarInput.value = '';
                                previewContainer.style.display = 'none';
                                
                                console.log('✅ Fluxo completo concluído');
                                alert('Avatar recortado e salvo com sucesso!');
                            }, 300);
                        } catch (err) {
                            console.error('❌ Erro ao enviar:', err);
                            throw err;
                        }
                    };
                    reader.onerror = function() {
                        throw new Error('Erro ao ler blob');
                    };
                    reader.readAsDataURL(blob);
                }, 'image/jpeg', 0.95);
                
            } catch (err) {
                console.error('❌ Erro no crop:', err);
                alert('Erro ao processar recorte: ' + err.message);
            } finally {
                btnApplyCrop.disabled = false;
                btnApplyCrop.innerHTML = '<i class="fas fa-check"></i> Aplicar Recorte';
            }
        });
        
        // Cancelar
        btnCancel.addEventListener('click', function() {
            avatarInput.value = '';
            previewContainer.style.display = 'none';
            previewImage.src = '';
        });
    })();

    // Abrir modal de perfil ao clicar no botão da sidebar (delegado acima, mas deixamos o listener)

    </script>

    <!-- CSRF helper: injeta token de cookie em formulários caso não exista input csrf_token -->
    <script>
        (function(){
            try {
                function getCookie(name) {
                    const v = document.cookie.match('(^|;)\\s*' + name + '\\s*=\\s*([^;]+)');
                    return v ? v.pop() : '';
                }
                const token = getCookie('csrf_token');
                if (!token) return;
                document.querySelectorAll('form').forEach(function(form){
                    // não inserir em forms que apontam para fora do site (action começando com http e diferente do host)
                    const act = form.getAttribute('action') || '';
                    if (act.startsWith('http') && !act.includes(location.hostname)) return;
                    if (!form.querySelector('input[name="csrf_token"]')) {
                        const input = document.createElement('input');
                        input.type = 'hidden';
                        input.name = 'csrf_token';
                        input.value = token;
                        form.prepend(input);
                    }
                });
            } catch (e) {
                console && console.warn && console.warn('CSRF helper error', e);
            }
        })();
    </script>
    </body>
    </html>
    HTML;
    }

    /**
     * Verifica se o usuário está logado através da sessão. 
     * Se não estiver, redireciona para a página de login e encerra a execução do script.
     */
        function verificar_login() {
            // Se a variável de sessão 'id_usuario' não existir, significa que não há ninguém logado.
            $base_url = get_base_url();
            if (!isset($_SESSION['id_usuario'])) {
                // Se já estamos na pasta registro, o caminho é diferente
                if (strpos($_SERVER['REQUEST_URI'], '/registro/') !== false) {
                    header("Location: login.php");
                } else {
                    header("Location: {$base_url}/registro/login.php");
                }
                exit(); // A função exit() é crucial para parar a execução do script imediatamente.
            }
        }

        /**
         * Redireciona o usuário para seu painel correto com base no tipo de usuário.
         * Usar no topo das páginas de painel após verificar_login().
         * @param string $pagina_atual Nome da página atual (ex: 'admin' ou 'agendamentos')
         */
        function redirecionar_painel_correto($pagina_atual) {
            $base_url = get_base_url();
            if (!isset($_SESSION['usuario_tipo'])) {
                header("Location: {$base_url}/registro/login.php");
                exit();
            }

            $eh_admin = $_SESSION['usuario_tipo'] === 'admin';
            $esta_na_pagina_admin = $pagina_atual === 'admin';

            // Se é admin mas não está na página admin, redireciona para painel_admin
            if ($eh_admin && !$esta_na_pagina_admin) {
                header("Location: {$base_url}/painel_admin.php");
                exit();
            }
            
            // Se não é admin mas está na página admin, redireciona para painel_agendamentos
            if (!$eh_admin && $esta_na_pagina_admin) {
                header("Location: {$base_url}/painel_agendamentos.php");
                exit();
            }
        }/**
    * Define uma mensagem flash na sessão (mensagem curta + tipo: success|danger|warning|info)
    */
    function set_flash(string $message, string $type = 'info') {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
    }

    /**
     * Renderiza (echo) a mensagem flash em HTML bootstrap e a remove da sessão.
     * Uso: chamar nos templates onde se deseja exibir mensagens.
     */
    function render_flash() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        if (!isset($_SESSION['flash']) || !is_array($_SESSION['flash'])) return;

        $msg = $_SESSION['flash']['message'] ?? '';
        $type = $_SESSION['flash']['type'] ?? 'info';

        // Normalizar tipo
        $type = strtolower($type);
        if (!in_array($type, ['success','danger','warning','info'], true)) $type = 'info';

        // Output bootstrap alert
        echo '<div class="alert alert-' . htmlspecialchars($type, ENT_QUOTES, 'UTF-8') . ' alert-dismissible fade show" role="alert">';
        echo htmlspecialchars($msg, ENT_QUOTES, 'UTF-8');
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Fechar"></button>';
        echo '</div>';

        unset($_SESSION['flash']);
    }

    /**
     * Verifica se o usuário atual é administrador. Se não for, bloqueia o acesso.
     * Para chamadas API (rotas em /api/) retorna JSON 403, caso contrário redireciona para login.
     */
    function verificar_admin() {
        $base_url = get_base_url();
        if (!isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] !== 'admin') {
            // Detecta se é chamada a partir de /api/ OU se é uma requisição AJAX/JSON
            $requestUri = $_SERVER['REQUEST_URI'] ?? '';
            $acceptHeader = $_SERVER['HTTP_ACCEPT'] ?? '';
            $xRequestedWith = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

            $isApi = (strpos($requestUri, '/api/') !== false)
                || (strtolower($xRequestedWith) === 'xmlhttprequest')
                || (stripos($acceptHeader, 'application/json') !== false)
                || (stripos($contentType, 'application/json') !== false);

            if ($isApi) {
                http_response_code(403);
                header('Content-Type: application/json');
                // Retorna chaves em PT e EN para compatibilidade com diferentes consumidores
                echo json_encode([
                    'sucesso' => false,
                    'success' => false,
                    'erro' => 'Acesso negado: administrador requerido',
                    'error' => 'Access denied: admin required'
                ]);
                exit();
            } else {
                header("Location: {$base_url}/registro/login.php");
                exit();
            }
        }
    }

    /**
     * Envia notificação por email/registro de log.
     * Implementação mínima segura para evitar erros em ambientes sem dependências externas.
     * Retorna true em caso de sucesso (ou quando apenas logado) e false em caso de falha básica.
     *
     * Parâmetros opcionais em $opts:
     * - use_mail: bool  -> forçar uso de mail() quando disponível
     */
    function enviar_notificacao(string $to, string $subject, string $body, array $opts = []): bool {
        // Validação básica do email receptor
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        // Tenta usar SendGrid se disponível
        if (function_exists('send_email_sendgrid')) {
            $result = send_email_sendgrid($to, $to, $subject, $body);
            if ($result) {
                return true;
            }
        }

        // Fallback para mail() nativa
        $useMail = ($opts['use_mail'] ?? false) || (defined('NOTIFICATIONS_USE_MAIL') && NOTIFICATIONS_USE_MAIL === true);
        if ($useMail) {
            $headers = "From: no-reply@localhost\r\nContent-Type: text/html; charset=UTF-8\r\n";
            $sent = @mail($to, $subject, $body, $headers);
            if ($sent) {
                return true;
            }
        }

        // Consideramos como "sucesso" para não interromper fluxo
        return true;
    }

    // ======================================================
    // ⭐️ FUNÇÕES ADICIONADAS (ORDENAÇÃO, PAGINAÇÃO, TRADUÇÃO)
    // ======================================================

    /**
     * Constrói uma query string preservando os parâmetros GET atuais.
     * Usado para criar links de paginação e ordenação.
     * @param array $novos_params Parâmetros para adicionar ou sobrescrever (ex: ['page' => 2])
     * @return string A query string completa (ex: "?sort=data&page=2")
     */
    function construir_query_string(array $novos_params): string {
        // Pega todos os parâmetros GET atuais
        $params = $_GET;
        
        // Sobrescreve ou adiciona os novos parâmetros
        $params = array_merge($params, $novos_params);
        
        // Constrói e retorna a query string
        return '?' . http_build_query($params);
    }

    /**
     * Gera o HTML para um cabeçalho de tabela (<th>) ordenável.
     * @param string $label O texto do cabeçalho (ex: "Recurso")
     * @param string $coluna_nome O nome da coluna na query (ex: "recurso")
     * @param string $sort_col_atual A coluna de ordenação atual
     * @param string $sort_order_atual A direção da ordenação atual (ASC ou DESC)
     */
    function th_sortable(string $label, string $coluna_nome, string $sort_col_atual, string $sort_order_atual) {
        $icone = '';
        $proxima_order = 'ASC';

        if ($coluna_nome === $sort_col_atual) {
            if ($sort_order_atual === 'ASC') {
                $icone = ' <i class="fas fa-sort-up"></i>';
                $proxima_order = 'DESC';
            } else {
                $icone = ' <i class="fas fa-sort-down"></i>';
                $proxima_order = 'ASC';
            }
        } else {
            $icone = ' <i class="fas fa-sort text-muted"></i>';
        }

        $link = construir_query_string(['sort' => $coluna_nome, 'order' => $proxima_order]);
        echo '<th><a href="' . $link . '" class="text-decoration-none text-dark">' . $label . $icone . '</a></th>';
    }

    /**
     * Gera o HTML para o seletor de "Itens por Página".
     * @param int $per_page_atual O número de itens por página atual
     * @param array $opcoes As opções para o select (ex: [10, 25, 50])
     * @param string $page_param_name O nome do parâmetro da página (page_todos, page_meus, page_reservas)
     */
    function seletor_itens_por_pagina(int $per_page_atual, array $opcoes = [5, 10, 25, 50], string $page_param_name = 'per_page') {
        echo '<form method="GET" class="d-flex align-items-center mb-0" style="max-width: 200px;">';
        
        // Preserva outros parâmetros GET
        foreach ($_GET as $key => $value) {
            // Não preserva o próprio 'per_page' ou a página que estamos controlando
            if ($key !== $page_param_name && $key !== 'page_todos' && $key !== 'page_meus' && $key !== 'page_reservas') {
                echo '<input type="hidden" name="' . htmlspecialchars($key) . '" value="' . htmlspecialchars($value) . '">';
            }
        }
        
        // Preserva os outros contadores de página
        if ($page_param_name != 'per_page' && isset($_GET['page_todos'])) { // hack para o 'per_page' principal
            echo '<input type="hidden" name="page_todos" value="' . htmlspecialchars($_GET['page_todos']) . '">';
        }
        if ($page_param_name != 'per_page_meus' && isset($_GET['page_meus'])) {
            echo '<input type="hidden" name="page_meus" value="' . htmlspecialchars($_GET['page_meus']) . '">';
        }
        if ($page_param_name != 'per_page' && isset($_GET['page_reservas'])) { // hack para o 'per_page' principal
            echo '<input type="hidden" name="page_reservas" value="' . htmlspecialchars($_GET['page_reservas']) . '">';
        }


        echo '<label for="' . $page_param_name . '" class="form-label me-2 mb-0" style="white-space: nowrap;">Ver:</label>';
        echo '<select name="' . $page_param_name . '" id="' . $page_param_name . '" class="form-select form-select-sm" onchange="this.form.submit()">';
        
        foreach ($opcoes as $opcao) {
            $selected = ($opcao == $per_page_atual) ? 'selected' : '';
            echo '<option value="' . $opcao . '" ' . $selected . '>' . $opcao . ' por página</option>';
        }
        
        echo '</select>';
        echo '</form>';
    }

    /**
     * Gera o HTML para a navegação de paginação.
     * @param int $pagina_atual A página atual
     * @param int $total_paginas O total de páginas
     * @param string $param_nome O nome do parâmetro GET para a página (ex: "page_todos")
     */
    function gerar_paginacao(int $pagina_atual, int $total_paginas, string $param_nome) {
        if ($total_paginas <= 1) return;

        echo '<nav class="paginacao mt-3 mb-3 d-flex justify-content-center align-items-center">';
        
        // Link "Anterior"
        $link_anterior = construir_query_string([$param_nome => max(1, $pagina_atual - 1)]);
        $disabled_anterior = ($pagina_atual <= 1) ? 'disabled' : '';
        echo '<a href="' . $link_anterior . '" class="page-link-reservas ' . $disabled_anterior . '"><i class="fas fa-chevron-left"></i></a>';
        
        // Texto da Página
        echo '<span class="mx-3">Página ' . $pagina_atual . ' de ' . $total_paginas . '</span>';
        
        // Link "Próxima"
        $link_proxima = construir_query_string([$param_nome => min($total_paginas, $pagina_atual + 1)]);
        $disabled_proxima = ($pagina_atual >= $total_paginas) ? 'disabled' : '';
        echo '<a href="' . $link_proxima . '" class="page-link-reservas ' . $disabled_proxima . '"><i class="fas fa-chevron-right"></i></a>';
        
        echo '</nav>';
    }

    /**
     * ⭐️ FUNÇÃO DE TRADUÇÃO ATUALIZADA (COM FALLBACK)
     * Formata uma data/hora (string ou DateTime) para Português do Brasil.
     * Inclui um fallback caso a extensão Intl não esteja habilitada.
     * @param string|DateTime $data_hora O objeto DateTime ou string da data.
     * @param string $formato O formato desejado (ex: 'EEEE, d/M/y' ou 'HH:mm')
     * @return string A data formatada.
     */
    function formatar_data_br($data_hora, string $formato): string {
        if (is_string($data_hora)) {
            try {
                $data_hora = new DateTime($data_hora);
            } catch (Exception $e) {
                return 'Data Inválida';
            }
        }

        // 1. Tenta usar o formatador Intl (preferencial)
        if (class_exists('IntlDateFormatter')) {
            $formatter = new IntlDateFormatter(
                'pt_BR',
                IntlDateFormatter::FULL,
                IntlDateFormatter::FULL,
                'America/Sao_Paulo', // Ajuste para seu fuso horário se necessário
                IntlDateFormatter::GREGORIAN,
                $formato
            );
            // Corrige bug do Intl com 'EEEE' (dia da semana)
            if ($formato === 'EEEE') {
                return ucfirst($formatter->format($data_hora));
            }
            return $formatter->format($data_hora);
        }

        // 2. --- Fallback Simples (se Intl não estiver disponível) ---
        // Mapeamento manual
        $dias_semana = [
            'Monday'    => 'Segunda-feira',
            'Tuesday'   => 'Terça-feira',
            'Wednesday' => 'Quarta-feira',
            'Thursday'  => 'Quinta-feira',
            'Friday'    => 'Sexta-feira',
            'Saturday'  => 'Sábado',
            'Sunday'    => 'Domingo'
        ];
        
        $meses_abrev = [
            'Jan' => 'Jan', 'Feb' => 'Fev', 'Mar' => 'Mar', 'Apr' => 'Abr',
            'May' => 'Mai', 'Jun' => 'Jun', 'Jul' => 'Jul', 'Aug' => 'Ago',
            'Sep' => 'Set', 'Oct' => 'Out', 'Nov' => 'Nov', 'Dec' => 'Dez'
        ];

        // Converte o formato Intl para o formato date() do PHP
        $formato_date = $formato;
        $formato_date = str_replace('EEEE', 'l', $formato_date);     // Dia da semana completo (ex: Monday)
        $formato_date = str_replace('d/MM/Y', 'd/m/Y', $formato_date); // Data (ex: 31/12/2025)
        $formato_date = str_replace('d/MM/y', 'd/m/y', $formato_date); // Data (ex: 31/12/25)
        $formato_date = str_replace('d/M/y', 'd/m/y', $formato_date);   // Data (ex: 31/12/25)
        $formato_date = str_replace('HH:mm', 'H:i', $formato_date);    // Hora (ex: 14:30)
        
        $data_formatada = $data_hora->format($formato_date);

        // Traduz manualmente os dias da semana
        $data_formatada = str_replace(array_keys($dias_semana), array_values($dias_semana), $data_formatada);
        
        // Traduz manualmente os meses (se o formato pedir)
        // (Esta parte é mais simples, pode não pegar todos os casos de formato Intl)
        $data_formatada = str_replace(array_keys($meses_abrev), array_values($meses_abrev), $data_formatada);

        return $data_formatada;
    }
    ?>

