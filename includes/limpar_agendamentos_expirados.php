<?php
/**
 * Script para limpar agendamentos expirados
 * Esse arquivo é incluído em session_sec.php para rodar automaticamente
 * Deleta agendamentos cuja data_hora_fim já passou OU cuja data_hora_inicio já passou
 */

if (!function_exists('limpar_agendamentos_expirados')) {
    function limpar_agendamentos_expirados() {
        try {
            global $pdo;
            
            // Se $pdo não está disponível, não faz nada
            if (!isset($pdo) || !$pdo) {
                error_log('limpar_agendamentos_expirados: PDO não disponível');
                return false;
            }
            
            // SQL para deletar agendamentos expirados
            // Deleta todos os agendamentos cuja data_hora_fim é menor que NOW()
            // OU cuja data_hora_inicio já passou (para agendamentos recorrentes)
            $sql_delete = "
                DELETE FROM agendamentos 
                WHERE data_hora_fim < NOW() 
                OR data_hora_inicio < NOW()
            ";
            
            $stmt = $pdo->prepare($sql_delete);
            $resultado = $stmt->execute();
            $deletados = $stmt->rowCount();
            
            // Log para debug
            error_log('limpar_agendamentos_expirados: ' . $deletados . ' agendamentos deletados');
            
            // Retorna quantidade deletada
            return $deletados;
            
        } catch (Exception $e) {
            // Log silencioso do erro
            error_log('Erro ao limpar agendamentos expirados: ' . $e->getMessage());
            return false;
        }
    }
}
?>