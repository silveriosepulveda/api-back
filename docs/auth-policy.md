# Política opcional de autenticação e autorização (`authPolicy.php`)

**Aplica-se a**: `apiV4/api-back` e projetos que o utilizam.

## Resumo

O `api-back` é genérico e **não impõe autenticação/autorização por padrão**. Um projeto pode fornecer, opcionalmente:

```text
api/backLocal/authPolicy.php
```

Se o arquivo existir, o middleware o carrega e usa as regras do projeto. Se não existir, o comportamento anterior é preservado: nenhum `401`/`403` novo é emitido.

## Contrato

O arquivo deve retornar um `array` com:

| Chave | Tipo | Obrigatória | Função |
|---|---|---|---|
| `authEnforce` | `bool` | não | Exige sessão válida nas rotas não públicas. |
| `permissionEnforce` | `bool` | não | Exige retorno `true` de `autorizar` nas rotas não públicas. |
| `permissionLog` | `bool` | não | Registra no `error_log` o que seria negado, sem bloquear. |
| `rotaPublica` | `callable(string $path): bool` | não | Rotas liberadas antes do login. |
| `autorizar` | `callable(string $path, array $usuario, array $menus, array $contexto): bool` | não | Autorização por projeto. |

Sem `rotaPublica`, nenhuma rota é considerada pública. Sem `autorizar`, a checagem de permissão é ignorada.

## Exemplo mínimo

```php
<?php
// api/backLocal/authPolicy.php

return [
    'authEnforce' => getenv('AUTH_ENFORCE') === 'true',
    'permissionEnforce' => getenv('PERMISSION_ENFORCE') === 'true',
    'permissionLog' => getenv('PERMISSION_LOG') === 'true',

    'rotaPublica' => static function (string $path): bool {
        return (bool) preg_match('#/usuarios/logarUsuario(/|$)#', $path);
    },

    'autorizar' => static function (
        string $path,
        array $usuario,
        array $menus,
        array $contexto
    ): bool {
        // Implemente a regra do seu sistema.
        // $usuario['chave_cadastro'], $usuario['administrador_sistema']
        // $menus: estrutura montada no login (itens/ações permitidos)
        // $contexto: path, method, get, post
        return true;
    },
];
```

## O que o middleware faz

Para requisições que não são `OPTIONS` nem públicas:

1. Se `authEnforce` for `true`:
   - exige `$_SESSION[session_id()]['usuario']` com `chave_cadastro`;
   - exige `disponivel='S'`;
   - caso contrário responde `401`.
2. Se `permissionEnforce` for `true`:
   - chama `autorizar($path, $usuario, $menus, $contexto)`;
   - se retornar `false`, responde `403`.
3. Se `permissionLog` for `true` e `permissionEnforce` for `false`:
   - chama `autorizar` somente para observar;
   - se retornar `false`, grava `[authPolicy] deny-would ...` no `error_log`;
   - a requisição continua.

A sessão continua sendo restaurada por `x-session-id` ou `sid`, como antes.

## `classeGeral`

`classeGeral` é um RPC genérico: a URL não contém a tabela. A política do projeto deve resolver o contexto pelo payload:

- `parametros`
- `filtros`
- `configuracoes`
- `dados`
- ou terceiro segmento da URL (JSON/base64)

Exemplo de decisão:

```text
classeGeral/consulta      -> tabela/classe -> leitura do item
classeGeral/manipula      -> chave existente ? Alterar : Cadastrar
classeGeral/excluir       -> Excluir
anexos                   -> tabela pai do anexo -> Alterar/Excluir
```

O `api-back` não altera `ClasseGeral`, `ManipulaDados` nem os métodos de `classeGeral`. A regra fica inteiramente no `authPolicy.php`/classes do projeto.

## `download_arquivo.php`

O download também exige sessão. Ele aceita:

- `x-session-id`/cookie de sessão;
- `sid` na query string para links abertos em nova aba.

Ele valida `realpath` e restringe ao diretório `caminhoApiLocal` (ou `DOCUMENT_ROOT` como fallback). Projetos que usam outro formato de sessão devem garantir que `$_SESSION[session_id()]['usuario']` ou `$_SESSION['usuarioLogado']` esteja preenchido.

## Rollout recomendado

1. Deixe `authEnforce=false` e `permissionEnforce=false`.
2. Implemente `rotaPublica` e `autorizar`.
3. Ative `authEnforce` em local/staging.
4. Valide login, telas, exports, anexos e `classeGeral`.
5. Ative `permissionEnforce` em local/staging.
6. Só depois habilite em produção.

## Compatibilidade

- Projeto sem `authPolicy.php`: comportamento antigo, sem checagens novas.
- Projeto com `authPolicy.php`: o comportamento é definido pelo próprio projeto.
- Nenhuma classe/método do `ClasseGeral` foi alterado para implementar essa política.
