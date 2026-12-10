<?php

namespace ClasseGeral;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception as PHPMailerException;

class Emails extends \ClasseGeral\ClasseGeral {

    //private string $emailOrigem = 'naoresponda@theplayeron.com.br';
    //private string $senhaOrigem = 'dvDezHX,L^pj#Rd?';

    public function enviarEmail($parametros, string $tipoRetorno = 'json'): string|array
    {        $retorno = ['sucesso' => false];

        $p = $parametros;
        //$destinatario = $this->antiInjection($p['destinatario']);
        $assunto = $this->antiInjection($p['assunto']);
        $mensagem = $this->antiInjection($p['mensagem']);
        
        try {
            // Carregar autoload do Composer
            $caminhoApi = $this->pegaCaminhoApi();
            
            // Carregar autoload do Composer
            $caminhoAutoload = $caminhoApi . 'api/api-back/vendor/autoload.php';
            if (file_exists($caminhoAutoload)) {
                require_once $caminhoAutoload;
            } else {
                // Tentar caminho alternativo
                $caminhoAutoload = __DIR__ . '/../../vendor/autoload.php';
                if (file_exists($caminhoAutoload)) {
                    require_once $caminhoAutoload;
                } else {
                    throw new \Exception('Arquivo autoload.php do Composer não encontrado');
                }
            }
            
            // Criar instância do PHPMailer usando autoload
            $mail = new PHPMailer(true);
            
            // Configurações do servidor SMTP próprio (cPanel/WHM)
            $mail->isSMTP();
            $mail->Host = $this->dadosEmailEnvio['servidor']; // Servidor SMTP local do cPanel/WHM
            $mail->SMTPAuth = true;
            $mail->Username = $this->dadosEmailEnvio['email']; // Email completo usado no cPanel
            $mail->Password = $this->dadosEmailEnvio['senha']; // Senha do email configurada no cPanel
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS; // SSL direto para porta 465
            $mail->Port = $this->dadosEmailEnvio['porta']; // Porta padrão do cPanel para SMTP com SSL
            $mail->CharSet = 'UTF-8';
            $mail->setLanguage('pt_br');
            $mail->SMTPOptions = array(
                'ssl' => array(
                    'verify_peer' => false,
                    'verify_peer_name' => false,
                    'allow_self_signed' => true
                )
            );
            
            // Remetente
            $mail->setFrom($this->dadosEmailEnvio['email']);
            
            // Destinatário
            if (is_array($p['destinatarios'])) {
                foreach ($p['destinatarios'] as $dest)
                    $mail->addAddress($dest);
            }else
                $mail->addAddress($p['destinatarios']);
            
            // Conteúdo do email
            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $mensagem;
            $mail->AltBody = strip_tags($mensagem); // Versão texto puro


            // Enviar email
            if ($mail->send()) {
                $retorno = ['sucesso' => true, 'mensagem' => 'Email enviado com sucesso'];
            } else {
                $retorno = ['sucesso' => false, 'mensagem' => 'Erro ao enviar email: ' . $mail->ErrorInfo];
            }
            
        } catch (\Exception $e) {
            $retorno = ['sucesso' => false, 'mensagem' => 'Erro ao enviar email: ' . $e->getMessage()];
        }

        return $tipoRetorno == 'json' ? json_encode($retorno) : $retorno;
    }

    /**
     * Envia e-mail HTML usando o SMTP configurado no .env.
     *
     * Diferente de enviarEmail(), não aplica antiInjection/strip_tags no
     * corpo — o HTML do template precisa chegar intacto (link incluso).
     *
     * Variáveis: MAIL_HOST, MAIL_PORT, MAIL_USERNAME, MAIL_PASSWORD,
     * MAIL_ENCRYPTION (tls|ssl), MAIL_FROM, MAIL_FROM_NAME, MAIL_REPLY_TO,
     * MAIL_INSECURE_TLS (1 para desabilitar verificação em hospedagem legada).
     *
     * @param string[] $destinatarios
     * @return array{sucesso:bool, mensagem:string}
     */
    public function enviarEmailHtml(array $destinatarios, string $assunto, string $html, string $texto = '', ?string $replyTo = null): array
    {
        dadosConexao::carregarEnvLocal();

        $host = trim((string)getenv('MAIL_HOST'));
        $porta = (int)(getenv('MAIL_PORT') ?: 587);
        $usuario = trim((string)getenv('MAIL_USERNAME'));
        $senha = (string)(getenv('MAIL_PASSWORD') ?: '');
        $encriptacao = strtolower(trim((string)(getenv('MAIL_ENCRYPTION') ?: 'tls')));
        $remetente = trim((string)(getenv('MAIL_FROM') ?: $usuario));
        $nomeRemetente = trim((string)(getenv('MAIL_FROM_NAME') ?: 'PlayerOn'));
        $replyTo = $replyTo ?? trim((string)(getenv('MAIL_REPLY_TO') ?: ''));

        if ($host === '' || $usuario === '' || $senha === '') {
            error_log('[Emails] SMTP não configurado: preencha MAIL_HOST/MAIL_USERNAME/MAIL_PASSWORD no .env');
            return ['sucesso' => false, 'mensagem' => 'SMTP não configurado no servidor'];
        }

        $destinatarios = array_values(array_filter($destinatarios, static function ($email) {
            return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL);
        }));

        if (count($destinatarios) === 0) {
            return ['sucesso' => false, 'mensagem' => 'Nenhum destinatário válido'];
        }

        try {
            $caminhoApi = $this->pegaCaminhoApi();
            $caminhoAutoload = rtrim($caminhoApi, '/') . '/api/api-back/vendor/autoload.php';
            if (!is_file($caminhoAutoload)) {
                $caminhoAutoload = __DIR__ . '/../../vendor/autoload.php';
            }
            if (is_file($caminhoAutoload)) {
                require_once $caminhoAutoload;
            }

            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $host;
            $mail->SMTPAuth = true;
            $mail->Username = $usuario;
            $mail->Password = $senha;
            $mail->SMTPSecure = $encriptacao === 'ssl'
                ? \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS
                : \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $porta > 0 ? $porta : 587;
            $mail->CharSet = 'UTF-8';
            $mail->setLanguage('pt_br');

            $inseguro = filter_var(getenv('MAIL_INSECURE_TLS') ?: '0', FILTER_VALIDATE_BOOLEAN);
            $mail->SMTPOptions = [
                'ssl' => [
                    'verify_peer' => !$inseguro,
                    'verify_peer_name' => !$inseguro,
                    'allow_self_signed' => $inseguro,
                ],
            ];

            $mail->setFrom($remetente !== '' ? $remetente : $usuario, $nomeRemetente !== '' ? $nomeRemetente : 'PlayerOn');
            foreach ($destinatarios as $destinatario) {
                $mail->addAddress($destinatario);
            }
            if ($replyTo !== '' && filter_var($replyTo, FILTER_VALIDATE_EMAIL)) {
                $mail->addReplyTo($replyTo);
            }

            $mail->isHTML(true);
            $mail->Subject = $assunto;
            $mail->Body = $html;
            $mail->AltBody = $texto !== '' ? $texto : strip_tags($html);

            $mail->send();
            return ['sucesso' => true, 'mensagem' => 'E-mail enviado'];
        } catch (\Throwable $e) {
            error_log('[Emails] falha ao enviar HTML: ' . $e->getMessage());
            return ['sucesso' => false, 'mensagem' => 'Falha ao enviar e-mail'];
        }
    }
}
