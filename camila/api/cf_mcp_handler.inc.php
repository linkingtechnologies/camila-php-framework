<?php
/*  This File is part of Camila PHP Framework
    Copyright (C) 2006-2026 Umberto Bresciani

    Camila PHP Framework is free software: you can redistribute it and/or modify
    it under the terms of the GNU General Public License as published by
    the Free Software Foundation, either version 3 of the License, or
    (at your option) any later version.

    Camila PHP Framework is distributed in the hope that it will be useful,
    but WITHOUT ANY WARRANTY; without even the implied warranty of
    MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
    GNU General Public License for more details.

    You should have received a copy of the GNU General Public License
    along with Camila PHP Framework. If not, see <http://www.gnu.org/licenses/>. */

/**
 * MCP Streamable HTTP transport handler.
 *
 * Intercepts ?mcp=1 requests and speaks JSON-RPC 2.0 / MCP protocol.
 * Authentication: callers must send `X-API-Key: <token>` where token matches
 * the `token` column in the users table (apiKeyDbAuth). This gives Camila a
 * real user context so audit fields and authorization work correctly.
 *
 * Usage in cf_api_controller.inc.php (after $api = new Api($config)):
 *   if (isset($_GET['mcp'])) {
 *       $apiKey   = $request->getHeader('X-API-Key')[0] ?? '';
 *       $basePath = $_SERVER['SCRIPT_NAME']; // cf_api.php's own path, prefix and all
 *       require_once(__DIR__ . '/cf_mcp_handler.inc.php');
 *       (new CamilaMcpHandler($api, $apiKey, $basePath))->handle();
 *       exit;
 *   }
 *
 * .mcp.json example:
 *   {
 *     "mcpServers": {
 *       "camila": {
 *         "type": "http",
 *         "url": "http://localhost/app/<appdir>/cf_api.php?mcp=1",
 *         "headers": { "X-API-Key": "<token>" }
 *       }
 *     }
 *   }
 */
class CamilaMcpHandler
{
    // Tools that need the mcp:write scope (OAuth mode only).
    const WRITE_TOOLS = ['create_record', 'update_record', 'delete_record'];

    private $api;
    private string $apiKey;
    private string $basePath;
    // OAuth mode: ['user_id' => int, 'scopes' => string[], ...] from
    // CamilaOAuth::validateAccessToken(); null for the legacy X-API-Key mode.
    private ?array $oauth;

    public function __construct($api, string $apiKey, string $basePath, ?array $oauth = null)
    {
        $this->api      = $api;
        $this->apiKey   = $apiKey;
        $this->basePath = $basePath;
        $this->oauth    = $oauth;
    }

    /** In OAuth mode, whether the token's scopes allow this tool (§8.3). */
    private function toolAllowed(string $name): bool
    {
        if ($this->oauth === null) {
            return true;
        }
        $needed = in_array($name, self::WRITE_TOOLS, true) ? CamilaOAuth::SCOPE_WRITE : CamilaOAuth::SCOPE_READ;
        return in_array($needed, $this->oauth['scopes'], true);
    }

    // -------------------------------------------------------------------------
    // JSON-RPC dispatch
    // -------------------------------------------------------------------------

    // Newest first. The answer to initialize is the client's version when it is
    // in this list, otherwise the newest one (MCP lifecycle, version negotiation).
    const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    // list_records page size: default and hard maximum. Claude truncates tool
    // results at about 150,000 characters, and without a limit the API returns
    // the whole table.
    const LIST_DEFAULT_SIZE = 100;
    const LIST_MAX_SIZE     = 200;

    public function handle(): void
    {
        // Streamable HTTP: no server-initiated SSE stream (GET) and no sessions
        // to terminate (DELETE), so only POST is served.
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if ($method !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            return;
        }

        // DNS rebinding guard (MCP transport spec): a browser page must not reach
        // this endpoint from a foreign origin. Clients that are not browsers send
        // no Origin and are not affected.
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ($origin !== '' && !self::isAllowedOrigin($origin)) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['jsonrpc' => '2.0', 'id' => null,
                'error' => ['code' => -32600, 'message' => 'Origin not allowed']]);
            return;
        }

        header('Content-Type: application/json');

        $raw = (string) file_get_contents('php://input');
        $rpc = json_decode($raw, true);

        if (!is_array($rpc)) {
            $this->respond(null, null, ['code' => -32700, 'message' => 'Parse error']);
            return;
        }

        // Notifications have no 'id' — respond 202 with no body
        if (!array_key_exists('id', $rpc)) {
            http_response_code(202);
            return;
        }

        $id     = $rpc['id'];
        $method = $rpc['method'] ?? '';
        $params = $rpc['params'] ?? [];

        switch ($method) {
            case 'initialize':
                $requested = is_array($params) ? (string) ($params['protocolVersion'] ?? '') : '';
                $this->respond($id, [
                    'protocolVersion' => in_array($requested, self::PROTOCOL_VERSIONS, true)
                        ? $requested : self::PROTOCOL_VERSIONS[0],
                    'capabilities'    => ['tools' => (object) []],
                    'serverInfo'      => ['name' => 'camila-mcp', 'version' => '1.0.0'],
                ]);
                break;

            case 'ping':
                $this->respond($id, (object) []);
                break;

            case 'tools/list':
                // Only the tools the token can call.
                $tools = array_values(array_filter($this->toolList(), fn($t) => $this->toolAllowed($t['name'])));
                $this->respond($id, ['tools' => $tools]);
                break;

            case 'tools/call':
                $this->callTool($id, (string) ($params['name'] ?? ''), (array) ($params['arguments'] ?? []));
                break;

            default:
                $this->respond($id, null, ['code' => -32601, 'message' => "Method not found: $method"]);
        }
    }

    // -------------------------------------------------------------------------
    // Tool registry
    // -------------------------------------------------------------------------

    private function toolList(): array
    {
        $str = fn(string $d): array => ['type' => 'string', 'description' => $d];
        $int = fn(string $d): array => ['type' => 'integer', 'description' => $d];

        return [
            $this->tool('app_status',    'Return application name and server timestamp.'),
            $this->tool('list_tables',   'List all data tables available in the application.'),
            $this->tool('describe_table','Get column schema for a table.',
                ['table' => $str('Table name (kebab-case)')],
                ['table']),
            $this->tool('list_records',
                'List records from a table with optional filters, sorting, and pagination. '
                . 'Filter syntax: "column,op,value" — operators: eq, neq, lt, le, gt, ge, cs (contains), sw, ew, in, bt, is (is null, no value), nis (not null). '
                . 'Prefix n to negate (e.g. ncs). '
                . 'Results are paginated: at most ' . self::LIST_MAX_SIZE . ' records per call (default '
                . self::LIST_DEFAULT_SIZE . '); "results" in the answer is the total count, use page to read further. '
                . 'Use include to return only the columns you need.',
                [
                    'table'   => $str('Table name (kebab-case)'),
                    'filter'  => ['type' => 'array', 'items' => ['type' => 'string'],
                                  'description' => 'AND filters: ["column,op,value", ...]'],
                    'order'   => $str('Sort: "column,asc" or "column,desc"'),
                    'size'    => $int('Page size, 1-' . self::LIST_MAX_SIZE . ' (default ' . self::LIST_DEFAULT_SIZE . ')'),
                    'page'    => $int('Page number (1-based, default 1)'),
                    'include' => $str('Comma-separated column names to return'),
                ],
                ['table']),
            $this->tool('get_record', 'Get a single record by ID.',
                ['table' => $str('Table name (kebab-case)'), 'id' => $str('Record ID')],
                ['table', 'id']),
            $this->tool('create_record', 'Create a new record in a table.',
                [
                    'table' => $str('Table name (kebab-case)'),
                    'data'  => ['type' => 'object', 'description' => 'Field values as key-value pairs (use kebab-case column names)'],
                ],
                ['table', 'data']),
            $this->tool('update_record', 'Partially update an existing record (only specified fields are changed).',
                [
                    'table' => $str('Table name (kebab-case)'),
                    'id'    => $str('Record ID'),
                    'data'  => ['type' => 'object', 'description' => 'Fields to update (kebab-case column names)'],
                ],
                ['table', 'id', 'data']),
            $this->tool('delete_record', 'Delete a record by ID.',
                ['table' => $str('Table name (kebab-case)'), 'id' => $str('Record ID')],
                ['table', 'id']),
        ];
    }

    private function tool(string $name, string $desc, array $props = [], array $required = []): array
    {
        return [
            'name'        => $name,
            'description' => $desc,
            'inputSchema' => [
                'type'       => 'object',
                'properties' => empty($props) ? (object) [] : $props,
                'required'   => $required,
            ],
        ];
    }

    // -------------------------------------------------------------------------
    // Tool execution
    // -------------------------------------------------------------------------

    private function callTool($id, string $name, array $args): void
    {
        // A known tool outside the token's scopes: 403 with the challenge Claude
        // reads to ask for more scopes (§8.1). Unknown names fall through to
        // the "Unknown tool" error below.
        if (!$this->toolAllowed($name) && in_array($name, array_column($this->toolList(), 'name'), true)) {
            CamilaOAuth::challenge(403, 'insufficient_scope', $id);
            return;
        }

        try {
            switch ($name) {
                case 'app_status':
                    $data = $this->apiCall('GET', '/status/app', null, []);
                    break;
                case 'list_tables':
                    $data = $this->apiCall('GET', '/tables', null, []);
                    break;
                case 'describe_table':
                    $data = $this->apiCall('GET', '/columns/' . rawurlencode($args['table'] ?? ''), null, []);
                    break;
                case 'list_records':
                    $q = [];
                    if (!empty($args['filter']))  $q['filter']  = (array) $args['filter'];
                    if (!empty($args['order']))   $q['order']   = $args['order'];
                    // Always paginate: "page=N,S" sets both offset and limit and makes
                    // the API return the total in "results". (page and size as two
                    // separate parameters would page by the API's default of 20.)
                    $size = (int) ($args['size'] ?? 0);
                    $size = $size > 0 ? min($size, self::LIST_MAX_SIZE) : self::LIST_DEFAULT_SIZE;
                    $page = max(1, (int) ($args['page'] ?? 1));
                    $q['page'] = $page . ',' . $size;
                    if (!empty($args['include'])) $q['include'] = $args['include'];
                    $data = $this->apiCall('GET', '/records/' . rawurlencode($args['table'] ?? ''), null, $q);
                    break;
                case 'get_record':
                    $data = $this->apiCall('GET',
                        '/records/' . rawurlencode($args['table'] ?? '') . '/' . rawurlencode($args['id'] ?? ''),
                        null, []);
                    break;
                case 'create_record':
                    $data = $this->apiCall('POST', '/records/' . rawurlencode($args['table'] ?? ''),
                        $args['data'] ?? [], []);
                    break;
                case 'update_record':
                    $data = $this->apiCall('PUT',
                        '/records/' . rawurlencode($args['table'] ?? '') . '/' . rawurlencode($args['id'] ?? ''),
                        $args['data'] ?? [], []);
                    break;
                case 'delete_record':
                    $data = $this->apiCall('DELETE',
                        '/records/' . rawurlencode($args['table'] ?? '') . '/' . rawurlencode($args['id'] ?? ''),
                        null, []);
                    break;
                default:
                    $this->respond($id, null, ['code' => -32602, 'message' => "Unknown tool: $name"]);
                    return;
            }
        } catch (\Throwable $e) {
            $this->respond($id, [
                'content' => [['type' => 'text', 'text' => 'Internal error: ' . $e->getMessage()]],
                'isError' => true,
            ]);
            return;
        }

        $isError = isset($data['__status']) && (int) $data['__status'] >= 400;
        unset($data['__status']);

        $this->respond($id, [
            'content' => [['type' => 'text', 'text' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)]],
            'isError' => $isError,
        ]);
    }

    // -------------------------------------------------------------------------
    // Internal API bridge
    // -------------------------------------------------------------------------

    /**
     * Calls the Camila API internally using RequestFactory::fromString().
     * The X-API-Key header is forwarded so apiKeyDbAuth authenticates the user.
     *
     * Multi-value params (e.g. filter) must be passed as PHP arrays; http_build_query
     * serialises them as filter[0]=...&filter[1]=... which RequestUtils::getParams()
     * then normalises back to filter[]=...  before parse_str.
     */
    private function apiCall(string $method, string $path, ?array $body, array $query): array
    {
        // The CRUD router consumes its middlewares (SimpleRouter::handle shifts
        // them off), so an Api instance authenticates only its first request:
        // a second handle() on it would run with no authentication and no
        // authorization. One tool call per HTTP request keeps that true; refuse
        // anything else instead of running it unauthenticated.
        static $calls = 0;
        if (++$calls > 1) {
            throw new \RuntimeException('Only one API call per MCP request is supported');
        }

        $uri = $this->basePath . $path;
        if (!empty($query)) {
            $uri .= '?' . http_build_query($query);
        }

        $headerLines = '';
        if ($this->apiKey !== '') {
            $headerLines .= 'X-API-Key: ' . $this->apiKey . "\n";
        }
        if ($body !== null) {
            $headerLines .= "Content-Type: application/json\n";
        }

        $bodyStr = $body !== null ? json_encode($body, JSON_UNESCAPED_UNICODE) : '';
        $raw     = $method . ' ' . $uri . "\n" . $headerLines . "\n" . $bodyStr;

        $request  = \Tqdev\PhpCrudApi\RequestFactory::fromString($raw);
        // OAuth mode: the synthetic request carries no credentials; the user is
        // passed in-process to ApiKeyDbAuthMiddleware, and only for this call.
        if ($this->oauth !== null) {
            CamilaMcpPrincipal::set((int) $this->oauth['user_id']);
        }
        try {
            $response = $this->api->handle($request);
        } finally {
            if ($this->oauth !== null) {
                CamilaMcpPrincipal::clear();
            }
        }

        $status  = $response->getStatusCode();
        $resBody = (string) $response->getBody();
        $data    = json_decode($resBody, true);

        if (!is_array($data)) {
            $data = ['raw' => $resBody];
        }
        if ($status >= 400) {
            $data['__status'] = $status;
        }
        return $data;
    }

    // -------------------------------------------------------------------------

    /**
     * Allowed browser origins: loopback hosts, the host of the public MCP URL
     * (CAMILA_MCP_OAUTH_RESOURCE) and any listed in CAMILA_MCP_ALLOWED_ORIGINS
     * (comma separated hosts). The request's own Host is deliberately not
     * trusted: under DNS rebinding it is the attacker's name too.
     */
    private static function isAllowedOrigin(string $origin): bool
    {
        $host = strtolower((string) parse_url($origin, PHP_URL_HOST));
        if ($host === '') {
            return false;
        }
        $host = trim($host, '[]');
        $allowed = ['localhost', '127.0.0.1', '::1'];
        if (defined('CAMILA_MCP_OAUTH_RESOURCE')) {
            $allowed[] = strtolower((string) parse_url(CAMILA_MCP_OAUTH_RESOURCE, PHP_URL_HOST));
        }
        if (defined('CAMILA_MCP_ALLOWED_ORIGINS')) {
            foreach (explode(',', (string) CAMILA_MCP_ALLOWED_ORIGINS) as $h) {
                $h = strtolower(trim($h));
                if ($h !== '') $allowed[] = $h;
            }
        }
        return in_array($host, $allowed, true);
    }

    private function respond($id, $result, ?array $error = null): void
    {
        $out = ['jsonrpc' => '2.0', 'id' => $id];
        if ($error !== null) {
            $out['error'] = $error;
        } else {
            $out['result'] = $result;
        }
        echo json_encode($out, JSON_UNESCAPED_UNICODE);
    }
}
