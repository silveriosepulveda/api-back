<?php
// Tratamento geral de erros: qualquer falha não tratada responde JSON {"erro": "..."}.
// Detalhe completo (classe, arquivo, linha, trace) vai só para error_log.
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
error_reporting(E_ALL);
ini_set('log_errors', 1);

/**
 * Created by PhpStorm.
 * User: Silverio
 * Date: 09/03/2017
 * Time: 16:30 teste
 */

//Instanciando o arquivo funcoes.class.php e vou tentar utilizado nos demais arquivos sem precisar instancia-lo novamente.
// CORS para credentialed cross-origin (ex.: dev React em localhost chamando
// a API direto, sem proxy). O browser EXIGE Origin explícito quando
// Allow-Credentials: true; '*' + credentials é rejeitado (axios: Network Error).
// Ecoa o Origin apenas para origens confiáveis; demais mantêm '*'.
function corsAllowedOrigin(): string
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    // Lista base (genérica/dev). Os domínios de cada PROJETO devem ficar no
    // `dadosConexao` do projeto (`origensPermitidasCors()` e
    // `dominiosPermitidosCors()`), não aqui — este arquivo é compartilhado.
    $permitidas = [
        'http://localhost:3000',
        'http://localhost:3001',
        'http://localhost:3002',
        'http://playeron.com',
        'http://playeron.com:8000',
        'http://playeronpay.com',
        'http://playeronpay.com:8001',
        'https://playeron.pokeron.app',
        'https://pay.pokeron.app',
        'https://testes.pokeron.app',
    ];
    $dominiosPermitidos = [];

    // Origens do projeto via dadosConexao (ex.: sancolor). Localiza o arquivo
    // por DOCUMENT_ROOT e, em fallback, relativo ao próprio api.class.php
    // (quando o api-back é cópia física dentro do projeto).
    $candidatos = [];
    $docRoot = rtrim($_SERVER['DOCUMENT_ROOT'] ?? '', '/');
    if ($docRoot !== '') {
        $candidatos[] = $docRoot . '/api/backLocal/classes/dadosConexao.class.php';
    }
    $candidatos[] = dirname(__DIR__, 2) . '/api/backLocal/classes/dadosConexao.class.php';
    foreach ($candidatos as $arqConexao) {
        if (is_file($arqConexao)) {
            // A classe pode já ter sido carregada pelo bootstrap/autoloader
            // por outra grafia de caminho (o require_once não deduplica
            // nesses casos) — reexigir aqui dá fatal "already in use".
            if (!class_exists('ClasseGeral\\dadosConexao', false)) {
                require_once $arqConexao;
            }
            break;
        }
    }
    if (class_exists('ClasseGeral\\dadosConexao')) {
        if (method_exists('ClasseGeral\\dadosConexao', 'origensPermitidasCors')) {
            $extras = \ClasseGeral\dadosConexao::origensPermitidasCors();
            if (is_array($extras)) {
                $permitidas = array_merge($permitidas, $extras);
            }
        }
        if (method_exists('ClasseGeral\\dadosConexao', 'dominiosPermitidosCors')) {
            $doms = \ClasseGeral\dadosConexao::dominiosPermitidosCors();
            if (is_array($doms)) {
                $dominiosPermitidos = $doms;
            }
        }
    }

    if ($origin === '') {
        return '*';
    }
    if (in_array($origin, $permitidas, true)) {
        return $origin;
    }

    // Subdomínios/portas dos domínios do projeto (ex.: www). Necessário porque
    // o front chama a API de outra origem (com credentials), e `*` +
    // `Allow-Credentials: true` é rejeitado pelo browser.
    $host = parse_url($origin, PHP_URL_HOST);
    if (is_string($host) && $host !== '') {
        foreach ($dominiosPermitidos as $dominio) {
            if ($host === $dominio || str_ends_with($host, '.' . $dominio)) {
                return $origin;
            }
        }
    }

    return '*';
}

$__corsOrigin = corsAllowedOrigin();
header('Access-Control-Allow-Origin: ' . $__corsOrigin);
// Lista explícita (não '*'): '*' não funciona como curinga em preflight COM credentials.
// Inclui X-Session-Id (sessão via header, usada pelo frontend em dev direto).
header('Access-Control-Allow-Headers: X-API-KEY, Origin, X-Requested-With, Content-Type, Accept, Authorization, X-Session-Id, X-App-Token, Access-Control-Request-Method, Access-Control-Request-Headers');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, PATCH, OPTIONS');
if ($__corsOrigin !== '*') {
    header('Access-Control-Allow-Credentials: true');
}

// Envelope único de erro: sempre JSON {"erro": "<mensagem>"} com HTTP 500.
// O detalhe (classe, arquivo, linha, trace) vai só para error_log — nunca para o browser.
function apiBackEnviarErroJson(string $mensagem, int $httpCode = 500): void
{
    error_log('[api-back] ' . $mensagem);
    if (headers_sent()) {
        return;
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    http_response_code($httpCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: ' . corsAllowedOrigin());
    echo json_encode(['erro' => $mensagem], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

set_exception_handler(function (\Throwable $e): void {
    error_log(sprintf(
        '[api-back] excecao %s: %s em %s:%d | trace: %s',
        get_class($e),
        $e->getMessage(),
        $e->getFile(),
        $e->getLine(),
        $e->getTraceAsString()
    ));
    apiBackEnviarErroJson($e->getMessage() !== '' ? $e->getMessage() : 'Erro interno na api-back', 500);
});

set_error_handler(function (int $errno, string $errstr, string $errfile = '', int $errline = 0): bool {
    // Respeita @ (error_reporting() == 0) e converte o resto em exceção p/ cair no envelope JSON.
    if (!(error_reporting() & $errno)) {
        return false;
    }
    throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

register_shutdown_function(function (): void {
    $error = error_get_last();
    if ($error === null) {
        return;
    }
    $fatais = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_RECOVERABLE_ERROR];
    if (!in_array($error['type'] ?? 0, $fatais, true)) {
        return;
    }
    $mensagem = sprintf(
        '%s em %s:%d',
        $error['message'] ?? 'Erro fatal',
        $error['file'] ?? '?',
        $error['line'] ?? 0
    );
    error_log('[api-back] fatal ' . $mensagem);
    apiBackEnviarErroJson($error['message'] ?? 'Erro fatal na api-back', 500);
});

use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Slim\Factory\AppFactory;

//use OpenSwoole\WebSocket\Server;
require __DIR__ . '/vendor/autoload.php';
$caminho = $_SERVER['DOCUMENT_ROOT'] . '/';
date_default_timezone_set('America/Sao_Paulo');


//$caminhoTemp = explode('/', pathinfo($_SERVER['SCRIPT_FILENAME'])['dirname']);
//unset($caminhoTemp[sizeof($caminhoTemp) - 1]);
//$caminho = join('/', $caminhoTemp) . '/';
$configuracoesAPIs = [];
if (is_file($caminho . 'api/backLocal/configuracoesAPIs.php')) {
    require_once $caminho . 'api/backLocal/configuracoesAPIs.php';
}

$app = AppFactory::create();
$app->setBasePath("/api/api-back");

$app->add(middleware: function (Request $request, $handler) {
    // Mesma regra CORS do topo (eco de Origin permitido; '*' sem credentials).
    $__corsOrigin = corsAllowedOrigin();
    $__corsHeaders = [
        'Access-Control-Allow-Origin' => $__corsOrigin,
        'Access-Control-Allow-Headers' => 'X-API-KEY, Origin, X-Requested-With, Content-Type, Accept, Authorization, X-Session-Id, X-App-Token, Access-Control-Request-Method, Access-Control-Request-Headers',
        'Access-Control-Allow-Methods' => 'GET, POST, PUT, DELETE, PATCH, OPTIONS',
    ];
    if ($__corsOrigin !== '*') {
        $__corsHeaders['Access-Control-Allow-Credentials'] = 'true';
    }
    if ($request->getMethod() === 'OPTIONS') {
        $response = new \Slim\Psr7\Response();
        foreach ($__corsHeaders as $__k => $__v) {
            $response = $response->withHeader($__k, $__v);
        }
        return $response
            ->withHeader('Access-Control-Max-Age', '86400')
            ->withStatus(200);
    }
    $response = $handler->handle($request);

    foreach ($__corsHeaders as $__k => $__v) {
        $response = $response->withHeader($__k, $__v);
    }
    return $response;
});

$secretKey = 'rYCBLhvichk%WPjM%ayW9x7Uv^pQUqRBY#%vpur9!2e9^Y3JYo';

// Política opcional do projeto. Sem este arquivo, api-back mantém o
// comportamento genérico anterior (nenhum 401/403 adicional).
$authPolicy = null;
$authPolicyFile = $caminho . 'api/backLocal/authPolicy.php';
if (is_file($authPolicyFile)) {
    $policyRetorno = require $authPolicyFile;
    if (is_array($policyRetorno)) {
        $authPolicy = $policyRetorno;
    }
}

$authMiddleware = function (Request $request, $handler) use ($secretKey, $app, $authPolicy) {
    $sessionId = $request->getHeaderLine('x-session-id');

    // Fallback p/ navegações sem header (ex.: window.open de exports):
    // a sessão viaja em ?sid= na URL. Aditivo — caminho do header intacto.
    if (!$sessionId) {
        $qp = $request->getQueryParams();
        $sessionId = $qp['sid'] ?? $qp['sessionId'] ?? '';
    }

    if ($sessionId && preg_match('/^[a-zA-Z0-9,-]+$/', $sessionId)) {
        session_id($sessionId);
    }
    @session_start();

    $authEnforce = is_array($authPolicy) && !empty($authPolicy['authEnforce']);
    $permissionEnforce = is_array($authPolicy) && !empty($authPolicy['permissionEnforce']);
    $permissionLog = is_array($authPolicy) && !empty($authPolicy['permissionLog']);
    $rotaPublica = is_array($authPolicy) && is_callable($authPolicy['rotaPublica'] ?? null)
        ? $authPolicy['rotaPublica']
        : null;

    $path = $request->getUri()->getPath();
    $publica = $rotaPublica !== null && $rotaPublica($path);
    $metodo = strtoupper($request->getMethod());

    if (($authEnforce || $permissionEnforce || $permissionLog) && $metodo !== 'OPTIONS' && !$publica) {
        $sid = session_id();
        $usuario = $_SESSION[$sid]['usuario'] ?? null;
        if (!is_array($usuario)
            || empty($usuario['chave_cadastro'])
            || (($usuario['disponivel'] ?? 'S') !== 'S')
        ) {
            if ($authEnforce || $permissionEnforce) {
                $response = $app->getResponseFactory()->createResponse(401);
                $response->getBody()->write(json_encode([
                    'erro' => 'Sessão inválida ou expirada.',
                ], JSON_UNESCAPED_UNICODE));
                return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
            }
        } elseif ($permissionEnforce || $permissionLog) {
            $autorizar = $authPolicy['autorizar'] ?? null;
            if (is_callable($autorizar)) {
                $menusSessao = $_SESSION[$sid]['menus'] ?? [];
                $contexto = [
                    'path' => $path,
                    'method' => $metodo,
                    'get' => $_GET,
                    'post' => $_POST,
                ];
                if (!$autorizar(
                    $path,
                    $usuario,
                    is_array($menusSessao) ? $menusSessao : [],
                    $contexto
                )) {
                    if ($permissionLog && !$permissionEnforce) {
                        error_log(sprintf(
                            '[authPolicy] deny-would usuario=%s path=%s metodo=%s',
                            (string)$usuario['chave_cadastro'],
                            $path,
                            $metodo
                        ));
                    } else {
                        $response = $app->getResponseFactory()->createResponse(403);
                        $response->getBody()->write(json_encode([
                            'erro' => 'Usuário sem permissão para esta operação.',
                        ], JSON_UNESCAPED_UNICODE));
                        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
                    }
                }
            }
        }
    }

    return $handler->handle($request);
};

$app->addRoutingMiddleware();
$errorMiddleware = $app->addErrorMiddleware(false, true, true);
$errorMiddleware->setDefaultErrorHandler(function (
    Request $request,
    \Throwable $exception,
    bool $displayErrorDetails,
    bool $logErrors,
    bool $logErrorDetails
) use ($app): Response {
    error_log(sprintf(
        '[api-back] excecao Slim %s: %s em %s:%d | trace: %s',
        get_class($exception),
        $exception->getMessage(),
        $exception->getFile(),
        $exception->getLine(),
        $exception->getTraceAsString()
    ));
    $response = $app->getResponseFactory()->createResponse(500);
    $response->getBody()->write(json_encode(
        ['erro' => $exception->getMessage() !== '' ? $exception->getMessage() : 'Erro interno na api-back'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
    ));
    $corsOrigin = corsAllowedOrigin();
    return $response
        ->withHeader('Content-Type', 'application/json; charset=utf-8')
        ->withHeader('Access-Control-Allow-Origin', $corsOrigin)
        ->withHeader('Access-Control-Allow-Headers', 'X-API-KEY, Origin, X-Requested-With, Content-Type, Accept, Authorization, X-Session-Id, X-App-Token, Access-Control-Request-Method, Access-Control-Request-Headers')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, PATCH, OPTIONS');
});

function descriptografaarray($valor)
{
    if (is_array($valor)) {
        $retorno = array();
        foreach ($valor as $key => $value) {
            if (!is_array($value)) {
                //echo $key . ' - ' . $value . "\n";
                //echo mb_detect_encoding($value) . "\n";
                $retorno[$key] = mb_convert_encoding(base64_decode(str_replace('_-_', '/', $value)), 'utf-8');
                //echo $key . ' - ' . $retorno[$key] . "\n";
            } else if (is_array($value)) {
                $retorno[$key] = descriptografaarray($value);
            }
        }
    } else {
        $retorno = $valor;
    }
    return $retorno;
}

//Fazendo alteracoes para adaptar a APILocal
$eSite = false;

function continuar(): bool
{
    global $eSite;

    if ($eSite && !isset($_SESSION[session_id()]))
        return false;
    else
        return true;
}

//Configuracao nova, para o caso de haverem mais de uma API, para o mesmo sistema
//$configuracoesAPIs = [];

//$caminhoTemp = explode('/', pathinfo($_SERVER['SCRIPT_FILENAME'])['dirname']);
//unset($caminhoTemp[sizeof($caminhoTemp) - 1]);
//$caminho = join('/', $caminhoTemp) . '/';

//if (is_file($caminho . 'backLocal/configuracoesAPIs.php')) {
//    require_once $caminho . 'backLocal/configuracoesAPIs.php';
//}

ini_set('display_errors', 0);

function validaApi($apiKey)
{
    return $apiKey == 'apiKey';
}

//Temporario tirar apos corrigir o App
$app->get('/centralCriadores/site/{funcao_executar}/{parametros}', function (Request $request, Response $response, $args) {
    $API = 'centralCriadores';
    $tabela = 'site';
    $funcaoExecutar = $args['funcao_executar'];
    if ($args['parametros'] != '*')
        $parametros = descriptografaarray(json_decode($args['parametros'], true));
    else
        $parametros = $args['parametros'];

    global $caminho;

    $arquivo = $caminho . 'api/backLocal/apiSite.class.php';

    require_once $arquivo;
    $classe = new $tabela();
    $response->getBody()->write($classe->$funcaoExecutar($parametros));
    return $response;
})->add($authMiddleware);

$app->post('/centralCriadores/site/{funcao_executar}', function (Request $request, Response $response, $args) {
    $API = 'centralCriadores';
    $tabela = 'site';
    $funcaoExecutar = $args['funcao_executar'];
    global $caminho;

    $arquivo = $caminho . 'api/backLocal/apiSite.class.php';

    require_once $arquivo;
    $classe = new $tabela();
    $parametros = [];
    if (isset($_POST['parametros']))
        $parametros = $_POST['parametros'];
    else if (isset($_POST))
        $parametros = $_POST;

    $retorno = $classe->$funcaoExecutar($parametros);
    $response->getBody()->write($retorno);

    return $response;
})->add($authMiddleware);

// [IAP] Assinaturas do app criadores — rotas ESTÁTICAS (padrão de /centralCriadores/site).
// A rota genérica /{API}/{tabela} só carrega o arquivo da API; assinaturasApp
// vive em backLocal/classes/ e o POST do app envia JSON (não $_POST).
// Whitelist: a classe herda helpers genéricos do ClasseGeral que não são endpoints.
$app->get('/centralCriadores/assinaturasApp/{funcao_executar}/{parametros}', function (Request $request, Response $response, $args) {
    $funcoesIapApp = ['configurarIap', 'listarPlanos', 'minhaAssinatura', 'validarCompra'];
    if (!in_array($args['funcao_executar'], $funcoesIapApp, true)) {
        $response->getBody()->write(json_encode(['erro' => 'Função não disponível.']));
        return $response->withStatus(404);
    }
    global $caminho;
    $_SESSION[session_id()]['caminhoApiLocal'] = $caminho;
    require_once $caminho . 'api/backLocal/classes/assinaturasApp.class.php';
    $classe = new assinaturasApp();
    $parametros = $args['parametros'];
    if ($parametros !== '*' && substr($parametros, 0, 1) == '{') {
        $parametros = descriptografaarray(json_decode($parametros, true));
    }
    $response->getBody()->write((string)($classe->{$args['funcao_executar']}($parametros) ?? ''));
    return $response;
})->add($authMiddleware);

$app->post('/centralCriadores/assinaturasApp/{funcao_executar}', function (Request $request, Response $response, $args) {
    $funcoesIapApp = ['configurarIap', 'listarPlanos', 'minhaAssinatura', 'validarCompra'];
    if (!in_array($args['funcao_executar'], $funcoesIapApp, true)) {
        $response->getBody()->write(json_encode(['erro' => 'Função não disponível.']));
        return $response->withStatus(404);
    }
    global $caminho;
    $_SESSION[session_id()]['caminhoApiLocal'] = $caminho;
    require_once $caminho . 'api/backLocal/classes/assinaturasApp.class.php';
    $classe = new assinaturasApp();
    $parametros = $_POST;
    if (empty($parametros)) {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        if (is_array($decoded)) {
            $parametros = $decoded;
        }
    }
    $response->getBody()->write((string)($classe->{$args['funcao_executar']}($parametros) ?? ''));
    return $response;
})->add($authMiddleware);

// [IAP] Webhooks estáticos das lojas — ANTES das rotas variáveis /{API}/{tabela}/{funcao}
// e /{tabela}/{funcao}: o Slim rejeita rota estática registrada depois de variável
// que a sombreia (erro 500 em TODA a API, não só no webhook).
// Sem authMiddleware: autenticação própria (segredo Pub/Sub / JWS da Apple).
// Ver sistema/api/backLocal/classes/assinaturasIapWebhook.class.php.
$app->post('/assinaturas/iap/google', function (Request $request, Response $response, $argumentos) {
    $caminho = $_SERVER['DOCUMENT_ROOT'] . '/';
    require_once $caminho . 'api/backLocal/classes/assinaturasIapWebhook.class.php';
    $webhook = new assinaturasIapWebhook();
    // Pub/Sub push não permite header customizado; aceita o segredo também
    // por query string (?secret=...).
    $segredo = $request->getHeaderLine('X-IAP-Secret');
    if ($segredo === '') {
        $params = $request->getQueryParams();
        $segredo = (string)($params['secret'] ?? '');
    }
    $resultado = $webhook->receberGoogle(
        (string)file_get_contents('php://input'),
        $segredo
    );
    $response->getBody()->write(json_encode($resultado['corpo'], JSON_UNESCAPED_UNICODE));
    return $response->withStatus($resultado['http']);
});

$app->post('/assinaturas/iap/apple', function (Request $request, Response $response, $argumentos) {
    $caminho = $_SERVER['DOCUMENT_ROOT'] . '/';
    require_once $caminho . 'api/backLocal/classes/assinaturasIapWebhook.class.php';
    $webhook = new assinaturasIapWebhook();
    $resultado = $webhook->receberApple((string)file_get_contents('php://input'));
    $response->getBody()->write(json_encode($resultado['corpo'], JSON_UNESCAPED_UNICODE));
    return $response->withStatus($resultado['http']);
});

$app->get('/{API}/{tabela}/{funcao_executar}/{parametros}', function (Request $request, Response $response, $args) {
    $API = $args['API'];
    $tabela = $args['tabela'];
    $funcaoExecutar = $args['funcao_executar'];
    $parametros = $args['parametros'];

    global $configuracoesAPIs;
    global $caminho;

    if (in_array($API, array_keys($configuracoesAPIs))) {
        $_SESSION[session_id()]['caminhoApiLocal'] = $caminho;

        if (substr($parametros, 0, 1) == '{') {
            $p = descriptografaarray(json_decode($parametros, true));
            $parametros = $p;
        }

        $arquivo = $caminho . 'api/backLocal/' . $configuracoesAPIs[$API]['arquivo'];

        //echo $arquivo . ' -- ' . $tabela . ' -- ' ;
        require_once $arquivo;
        $classe = new $tabela();
        $response->getBody()->write($classe->$funcaoExecutar($parametros));
        return $response;
    }
})->add($authMiddleware);

$app->post('/{API}/{tabela}/{funcao_executar}', function (Request $request, Response $response, $args) {
    $API = $args['API'];
    $tabela = $args['tabela'];
    $funcaoExecutar = $args['funcao_executar'];

    global $configuracoesAPIs;
    global $caminho;

    if (in_array($API, array_keys($configuracoesAPIs))) {
//        @session_start();
        $_SESSION[session_id()]['caminhoApiLocal'] = $caminho;

        $arquivo = $caminho . 'api/backLocal/' . $configuracoesAPIs[$API]['arquivo'];

        require_once $arquivo;
        $classe = new $tabela();
        $parametros = [];
        if (isset($_POST['parametros']))
            $parametros = $_POST['parametros'];
        else if (isset($_POST))
            $parametros = $_POST;

        //$parametros = isset($_POST['parametros']) ? $_POST['parametros'] : [];
        $retorno = $classe->$funcaoExecutar($parametros);
        $response->getBody()->write($retorno);
    }
    return $response;
})->add($authMiddleware);

$app->get('/appPlayers/appPlayers/{funcao_executar}', function (Request $request, Response $response, $args) {
    $funcaoExecutar = $args['funcao_executar'];

    global $caminho;

    continuar();
    $_SESSION[session_id()]['caminhoApiLocal'] = $caminho;
    require_once $caminho . 'api/backLocal/appPlayers.class.php';
    $classe = new appPlayers();
    $parametros = $request->getQueryParams();
    $response->getBody()->write((string)($classe->$funcaoExecutar($parametros) ?? ''));
    return $response;
})->add($authMiddleware);

$app->get('/{tabela}/{funcao_executar}/{parametros}', function (Request $request, Response $response, $argumentos) {
    $tabela = $argumentos['tabela'];
    $nomeClasse = $tabela;
    $funcaoExecutar = $argumentos['funcao_executar'];
    $parametros = $argumentos['parametros'];

    // Defesa: segmento {parametros} ausente (ex.: proxy/WAF que altera o path).
    // Retorna 400 limpo em vez de deixar a função quebrar com null.
    if (!is_string($parametros) || $parametros === '') {
        error_log('[api.class.php] parametros ausentes na rota GET: tabela=' . $tabela . ' funcao=' . $funcaoExecutar);
        $response->getBody()->write(json_encode(['erro' => 'Parâmetros ausentes na URL']));
        return $response->withStatus(400);
    }
    $arq = '';

    continuar();
    if (substr($parametros, 0, 1) == '{') {
        $p = json_decode($parametros, true);
        $p = descriptografaarray($p);
        $parametros = $p;
    }

    $classe = null;

    require_once 'vendor/autoload.php';;
    $conex = new \ClasseGeral\ClasseGeral();
    $caminhoApi = $conex->pegaCaminhoApi();

    //Fazendo alteracoes para adaptar classeGeralLocal.
    // (corrigido: path com api/, require_once + FQCN \ClasseGeral\classeGeralLocal.
    // Antes era código morto e caía sempre na base — ex.: buscarAnexos da galeria.)
    if ($tabela == 'classeGeral') {
        $usarClasseGeralLocal = false;

        // Funções de autocompletar foram movidas para a classe dedicada AutoCompleta
        $funcoesAutocomplete = ['completaCampo', 'completaCampoPorNomeDecampo', 'listaTabelasPorNomeDecampo'];
        if (in_array($funcaoExecutar, $funcoesAutocomplete)) {
            $arq = $caminhoApi . 'api/api-back/src/AutoCompleta.php';
            $nomeClasse = 'ClasseGeral\AutoCompleta';
        } else {
            $arqClasseLocal = $caminhoApi . 'api/backLocal/classes/classeGeralLocal.class.php';
            if (is_file($arqClasseLocal)) {
                require_once($arqClasseLocal);
                $tmpClasseGeralLocal = new \ClasseGeral\classeGeralLocal();
                if (method_exists($tmpClasseGeralLocal, $funcaoExecutar)) {
                    $classe = $tmpClasseGeralLocal;
                    $usarClasseGeralLocal = true;
                }
            }

            if (!$usarClasseGeralLocal) {
                $classe = new ClasseGeral\ClasseGeral();
            }
        }
    } elseif($tabela == 'usuarios'){
        if (is_file($caminhoApi . 'api/backLocal/classes/usuarios.class.php'))
            $arq = $caminhoApi . 'api/backLocal/classes/usuarios.class.php';
        else {
            $arq = $caminhoApi . 'api/api-back/classes/usuarios.class.php';
            $nomeClasse = 'usuariosApi';
        }
    } elseif($tabela == 'AutoCompleta') {
        $arq = $caminhoApi . 'api/api-back/src/AutoCompleta.php';
        $nomeClasse = 'ClasseGeral\AutoCompleta';
    } else
        //Fazendo alteracoes para adaptar a APILocal
        //if (is_file($_SESSION[session_id()]['caminhoApiLocal'] . 'backLocal/classes/' . $tabela . '.class.php')) {
        $arq = '';


    $arq = $arq == '' ? $caminhoApi . 'api/backLocal/classes/' . $nomeClasse . '.class.php' : $arq;

    if (is_file($arq)) {
        require_once($arq);
        $classe = new $nomeClasse();
    } elseif (is_file('classes/' . $nomeClasse . '.class.php')) {
        require_once('classes/' . $nomeClasse . '.class.php');
        $classe = new $nomeClasse();
    }


    // Funções legadas de export/download escrevem o binário direto (echo)
    // e retornam null — o cast evita TypeError no Slim em PHP 8+.
    $response->getBody()->write((string)($classe->$funcaoExecutar($parametros) ?? ''));
    return $response;
})->add($authMiddleware);

// [EVENT LOG] Rota ESTÁTICA para playerOnPay (precisa vir ANTES da rota variável /{tabela}/{funcao})
$app->post('/eventLogTransacoes/criarLog', function (Request $request, Response $response, $argumentos) {
    continuar();
    $caminho = $_SERVER['DOCUMENT_ROOT'] . '/';
    require_once $caminho . 'api/backLocal/classes/EventLogTransacoes.class.php';
    $eventLog = new EventLogTransacoes();

    $raw = file_get_contents('php://input');
    $dados = json_decode($raw, true);
    if (!is_array($dados)) {
        $dados = $_POST;
    }

    $chaveTransacao = (int)($dados['chave_transacao'] ?? 0);
    $etapa = $dados['etapa'] ?? '';
    $status = $dados['status'] ?? 'sucesso';

    $payloadEnvio = isset($dados['payload_envio']) ? json_decode($dados['payload_envio'], true) ?? $dados['payload_envio'] : null;
    $payloadRetorno = isset($dados['payload_retorno']) ? json_decode($dados['payload_retorno'], true) ?? $dados['payload_retorno'] : null;
    $erroMensagem = $dados['erro_mensagem'] ?? null;
    $httpCode = isset($dados['http_code']) ? (int)$dados['http_code'] : null;
    $chaveUsuario = isset($dados['chave_usuario']) ? (int)$dados['chave_usuario'] : null;

    $resultado = $eventLog->logar(
        $chaveTransacao,
        $etapa,
        $status,
        $payloadEnvio,
        $payloadRetorno,
        $erroMensagem,
        $httpCode,
        $chaveUsuario
    );

    $response->getBody()->write(json_encode([
        'sucesso' => $resultado !== false,
        'chave_log' => $resultado
    ]));
    return $response;
})->add($authMiddleware);

$app->post('/{tabela}/{funcao}', function (Request $request, Response $response, $argumentos) {
    continuar();
    $tabela = $argumentos['tabela'];
    $funcao = $argumentos['funcao'];

    // Lê os dados enviados via POST. Suporte tanto application/x-www-form-urlencoded
    // (preenche $_POST) quanto application/json (dados em php://input).
    $postData = $_POST;
    if (empty($postData)) {
        $input = file_get_contents('php://input');
        $decoded = json_decode($input, true);
        if (is_array($decoded)) {
            $postData = $decoded;
        }
    }

    if ($tabela == 'classeGeral') {
        // Paridade com a rota GET: prefere o override do projeto
        // (backLocal/classes/classeGeralLocal) quando ele define o método —
        // ex.: anexarArquivos da galeria (tabela_fotos). Senão, base.
        $classe = null;
        require_once 'vendor/autoload.php';;
        $conex = new \ClasseGeral\ClasseGeral();
        $caminhoApi = $conex->pegaCaminhoApi();
        $arqClasseLocal = $caminhoApi . 'api/backLocal/classes/classeGeralLocal.class.php';
        if (is_file($arqClasseLocal)) {
            require_once($arqClasseLocal);
            $tmpClasseGeralLocal = new \ClasseGeral\classeGeralLocal();
            if (method_exists($tmpClasseGeralLocal, $funcao)) {
                $classe = $tmpClasseGeralLocal;
            }
        }
        if ($classe === null) {
            $classe = new \ClasseGeral\ClasseGeral();
        }
    } else {
        require_once 'vendor/autoload.php';;
        $conex = new \ClasseGeral\ClasseGeral();
        $caminhoApi = $conex->pegaCaminhoApi();

        // Paridade com a rota GET: `usuarios` vive no api-back (classe `usuariosApi`).
        // Mantém a comparação backLocal primeiro.
        $nomeClasse = $tabela;
        if ($tabela == 'usuarios' && !is_file($caminhoApi . 'api/backLocal/classes/usuarios.class.php')) {
            $arq = $caminhoApi . 'api/api-back/classes/usuarios.class.php';
            $nomeClasse = 'usuariosApi';
        } else {
            //Fazendo alteracoes para adaptar a APILocal
            $arq = '';
            $arq = $caminhoApi . 'api/backLocal/classes/' . $tabela . '.class.php';
        }

        if (is_file($arq))
            require_once($arq);
        elseif (is_file('classes/' . $tabela . '.class.php'))
            require_once('classes/' . $tabela . '.class.php');

        $classe = new $nomeClasse();
    }
    $response->getBody()->write($classe->$funcao($postData));
    return $response;
})
    ->add($authMiddleware);

//Anexar Arquivos
$app->post('/anexarArquivos', function (Request $request, Response $response, $argumentos) {
    continuar();
    $cam = $_SESSION[session_id()]['caminhoApiLocal'];
    if (is_file($cam . 'api/backLocal/classes/classeGeralLocal.class.php')) {
        require_once $cam . 'api/backLocal/classes/classeGeralLocal.class.php';
        $anexar = new \ClasseGeral\classeGeralLocal();
    } else {
        //require_once 'classes/classeGeral.class.php';
        //$anexar = new classeGeral();
        $anexar = new ClasseGeral\ClasseGeral();
    }

    $response->getBody()->write($anexar->anexarArquivos($_POST, $_FILES));
    return $response;
    //return $anexar->anexarArquivos($_POST, $_FILES);
})->add($authMiddleware);

$app->options('/{routes:.+}', function ($request, $response, $args) {
    return $response
        ->withHeader('Access-Control-Allow-Origin', '*')
        ->withHeader('Access-Control-Allow-Headers', 'X-Requested-With, Content-Type, Accept, Origin, Authorization, X-Session-Id')
        ->withHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, DELETE, OPTIONS');
});

$app->run();
//*/
?>
