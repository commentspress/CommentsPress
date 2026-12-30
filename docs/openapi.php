<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../config/connections.php';
require_once __DIR__ . '/../library/functions.php';

if (getenv('APP_ENV') !== 'testing') {
    session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
    if (!IsLoggedInAndHasAccess()) {
        header('Location: ' . cp_url('accounts/?action=login'));
        exit;
    }
}

// Paths below start with a slash, so the server URL is the app's folder without its last one.
$docsServer = rtrim(cp_base(), '/') ?: '/';

// Embedded OpenAPI YAML (moved from raw file to prevent direct access)
$openapiYaml = <<<"YAML"
openapi: 3.0.3
info:
  title: CommentsPress API
  description: Comments administration API – comments, users, contact form, conversations.
  version: 1.0.0

servers:
  - url: {$docsServer}
    description: Relative to your deployment (e.g. http://localhost:8000)

paths:
  # ==================== REST API v1 (path-based) ====================
  /api/v1:
    get:
      tags: [v1]
      summary: API root / capability discovery
      responses:
        '200':
          description: API metadata. The version is only there for a signed-in user with a role

  /api/v1/auth/login:
    post:
      tags: [v1 auth]
      summary: Log in, returns access + refresh tokens
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [email, password]
              properties:
                email: { type: string, format: email }
                password: { type: string }
      responses:
        '200':
          description: Token pair and user
          content:
            application/json:
              schema:
                type: object
                properties:
                  user: { type: object }
                  access_token: { type: string }
                  refresh_token: { type: string }
                  token_type: { type: string, example: Bearer }
                  expires_in: { type: integer }
        '400': { description: Invalid credentials }

  /api/v1/auth/register:
    post:
      tags: [v1 auth]
      summary: Register a new user
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [displayName, email, password]
              properties:
                displayName: { type: string }
                email: { type: string, format: email }
                password: { type: string, description: "8+ chars incl. upper, lower, number, symbol" }
      responses:
        '201': { description: Created }
        '409': { description: Email already exists }

  /api/v1/auth/refresh:
    post:
      tags: [v1 auth]
      summary: Exchange a refresh token for a new token pair
      requestBody:
        content:
          application/json:
            schema:
              type: object
              properties:
                refresh_token: { type: string }
      responses:
        '200': { description: New token pair }
        '401': { description: Invalid/expired refresh token }

  /api/v1/me:
    get:
      tags: [v1 auth]
      security: [{ bearerAuth: [] }]
      summary: Current authenticated user
      responses:
        '200': { description: User profile }
        '401': { description: Unauthorized }

  /api/v1/pages/{slug}/comments:
    get:
      tags: [v1 comments]
      summary: List a page's comments (nested, paginated)
      parameters:
        - { name: slug, in: path, required: true, schema: { type: string } }
        - { name: page, in: query, schema: { type: integer, default: 1 } }
        - { name: per_page, in: query, schema: { type: integer, default: 20, maximum: 100 } }
        - { name: sort, in: query, schema: { type: string, enum: [oldest, newest], default: oldest } }
        - { name: max_depth, in: query, schema: { type: integer }, description: "Limit reply nesting; omit for unlimited, 0 for flat" }
      responses:
        '200':
          description: Paginated comment tree
          content:
            application/json:
              schema:
                type: object
                properties:
                  data: { type: array, items: { type: object } }
                  meta:
                    type: object
                    properties:
                      total: { type: integer }
                      page: { type: integer }
                      per_page: { type: integer }
                      total_pages: { type: integer }
                  page_info: { type: object }
    post:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Create a comment (optionally a reply via parentId)
      parameters:
        - { name: slug, in: path, required: true, schema: { type: string } }
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [body]
              properties:
                body: { type: string }
                parentId: { type: string, nullable: true }
      responses:
        '201': { description: Created comment }
        '403': { description: Comments locked }
        '429': { description: Rate limited }

  /api/v1/pages/comments:
    get:
      tags: [v1 comments]
      summary: Same list, with the page name in the query
      description: Use this when a page name holds a slash. Many Apache hosts answer 404 to an encoded slash in the path.
      parameters:
        - { name: slug, in: query, required: true, schema: { type: string } }
        - { name: page, in: query, schema: { type: integer, default: 1 } }
        - { name: per_page, in: query, schema: { type: integer, default: 20, maximum: 100 } }
        - { name: sort, in: query, schema: { type: string, enum: [oldest, newest], default: oldest } }
        - { name: max_depth, in: query, schema: { type: integer } }
      responses:
        '200': { description: Paginated comment tree }
        '400': { description: No page name }
    post:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Create a comment, with the page name in the query
      parameters:
        - { name: slug, in: query, required: true, schema: { type: string } }
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [body]
              properties:
                body: { type: string }
                parentId: { type: string, nullable: true }
      responses:
        '201': { description: Created comment }
        '400': { description: No page name }
        '403': { description: Comments locked }
        '429': { description: Rate limited }

  /api/v1/comments/{id}:
    patch:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Edit your own comment
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      requestBody:
        required: true
        content:
          application/json:
            schema: { type: object, required: [body], properties: { body: { type: string } } }
      responses:
        '200': { description: Updated }
        '403': { description: Not the author }
        '404': { description: Not found }
    delete:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Soft-delete your own comment (moderators may delete any)
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      responses:
        '200': { description: Deleted }
        '403': { description: Not the author }

  /api/v1/comments/{id}/vote:
    post:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Up/down/clear vote on a comment
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [value]
              properties: { value: { type: integer, enum: [-1, 0, 1] } }
      responses:
        '200':
          description: Aggregate score
          content:
            application/json:
              schema:
                type: object
                properties:
                  commentId: { type: string }
                  score: { type: integer }
                  your_vote: { type: integer }

  /api/v1/comments/{id}/flag:
    post:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Flag a comment as spam or offensive
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      requestBody:
        content:
          application/json:
            schema:
              type: object
              properties:
                message: { type: string, maxLength: 255 }
                type: { type: string, enum: [spam, offensive], default: spam }
      responses:
        '200': { description: You flagged it already and nobody has looked at it yet }
        '201': { description: Flagged }

  /api/v1/moderation/queue:
    get:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: List unapproved comments for the resolved client (moderator only)
      responses:
        '200': { description: Queue of pending comments }
        '403': { description: Moderator access required }

  /api/v1/moderation/flagged:
    get:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: List flagged comments for the resolved client (moderator only)
      responses:
        '200': { description: Flagged comments with reason/type }
        '403': { description: Moderator access required }

  /api/v1/moderation/bulk:
    post:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: Bulk approve/reject comments (moderator only)
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [ids, action]
              properties:
                ids: { type: array, items: { type: string } }
                action: { type: string, enum: [approve, reject] }
      responses:
        '200': { description: "{ processed: N }" }
        '400': { description: "ids[] and action required" }
        '403': { description: Moderator access required }

  /api/v1/comments/{id}/approve:
    post:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: Approve a comment (moderator only)
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      responses:
        '200': { description: Approved }
        '403': { description: Moderator access required }

  /api/v1/comments/{id}/reject:
    post:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: Reject a comment (moderator only)
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      responses:
        '200': { description: Rejected }
        '403': { description: Moderator access required }

  /api/v1/chat/config:
    get:
      tags: [v1 chat]
      summary: Chat widget config for the resolved client (enabled + greeting)
      responses:
        '200': { description: "{ enabled, greeting }" }

  /api/v1/chat/threads:
    post:
      tags: [v1 chat]
      summary: Start a chat thread
      requestBody:
        content:
          application/json:
            schema: { type: object, properties: { email: { type: string } } }
      responses:
        '201': { description: "{ threadId }" }
    get:
      tags: [v1 chat]
      security: [{ bearerAuth: [] }]
      summary: List chat threads for the client (moderator only)
      responses:
        '200': { description: Threads with message counts }
        '403': { description: Moderator access required }

  /api/v1/chat/threads/{id}:
    get:
      tags: [v1 chat]
      summary: Get a chat thread's messages
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      responses:
        '200': { description: "{ threadId, messages }" }
        '404': { description: Not found }

  /api/v1/chat/threads/{id}/messages:
    post:
      tags: [v1 chat]
      summary: Post a message; may return a bot auto-reply
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      requestBody:
        required: true
        content:
          application/json:
            schema: { type: object, required: [message], properties: { message: { type: string } } }
      responses:
        '201': { description: "{ messages, botReply }" }
        '404': { description: Not found }

  /api/v1/contact:
    post:
      tags: [v1 contact]
      summary: Submit a contact form (honeypot-protected, per-client recipients)
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [email, message]
              properties:
                email: { type: string, format: email }
                subject: { type: string }
                message: { type: string }
                website: { type: string, description: "Honeypot — leave empty; bots that fill it are dropped" }
      responses:
        '201': { description: Received }
        '400': { description: Valid email and message required }

  # ==================== Legacy endpoints (deprecated) ====================
  /comments/:
    post:
      deprecated: true
      summary: Comments API (legacy)
      description: |
        Use query or body `action` with one of: get, submit, mod, del, moderate.
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                action:
                  type: string
                  enum: [get, submit, mod, del, moderate]
                slug:
                  type: string
                  description: Page slug (for get, submit)
                body:
                  type: string
                  description: Comment text (submit, mod)
                id:
                  type: string
                  description: Comment id (mod, del, moderate)
                parentId:
                  type: string
                  nullable: true
                guest:
                  type: boolean
                  description: Submit as guest (submit)
                type:
                  type: string
                  enum: [approve, reject]
                  description: For moderate
      responses:
        '200':
          description: Success
        '201':
          description: Created
        '400':
          description: Bad Request
        '403':
          description: Forbidden
        '404':
          description: Not Found
        '500':
          description: Server Error
      security:
        - bearerAuth: []
        - []
  /form/:
    post:
      summary: Contact form submit
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              required: [email, body, subject]
              properties:
                action:
                  type: string
                  example: submit
                email:
                  type: string
                  format: email
                body:
                  type: string
                subject:
                  type: string
      responses:
        '201':
          description: Message saved
        '400':
          description: Bad Request
        '500':
          description: Server Error
  /users/:
    post:
      summary: Users API
      description: action = login | register. For profile use GET with Bearer token.
      requestBody:
        content:
          application/json:
            schema:
              type: object
              properties:
                action:
                  type: string
                  enum: [login, register]
                email:
                  type: string
                  format: email
                password:
                  type: string
                displayName:
                  type: string
      responses:
        '200':
          description: Success (login returns token and userInfo)
        '201':
          description: Registered
        '400':
          description: Bad Request
    get:
      summary: User profile (requires Bearer token)
      parameters:
        - name: action
          in: query
          schema:
            type: string
            example: profile
      responses:
        '200':
          description: User data
        '400':
          description: Invalid token
      security:
        - bearerAuth: []
  /conversations/:
    post:
      summary: Conversations API
      requestBody:
        required: true
        content:
          application/json:
            schema:
              type: object
              properties:
                action:
                  type: string
                  enum: [get, submit]
                threadId:
                  type: string
                  nullable: true
                  description: Omit or null to start new thread
                message:
                  type: string
      responses:
        '200':
          description: Success
        '201':
          description: Message sent
        '400':
          description: Bad Request
        '500':
          description: Server Error

components:
  securitySchemes:
    bearerAuth:
      type: http
      scheme: bearer
      bearerFormat: JWT
      description: JWT from /users/ login response
YAML;

// A small hand-maintained JSON equivalent so the spec can be requested as JSON
$openapiJson = json_encode([
    'openapi' => '3.0.3',
    'info' => [
        'title' => 'CommentsPress API',
        'description' => 'Comments administration API – comments, users, contact form, conversations.',
        'version' => '1.0.0'
    ],
    'servers' => [ ['url' => $docsServer, 'description' => 'Relative to your deployment (e.g. http://localhost:8000)'] ],
    'paths' => [
        '/comments/' => [
            'post' => [
                'summary' => 'Comments API',
                'description' => 'Use query or body `action` with one of: get, submit, mod, del, moderate.',
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'properties' => [
                                    'action' => ['type' => 'string','enum' => ['get','submit','mod','del','moderate']],
                                    'slug' => ['type' => 'string','description' => 'Page slug (for get, submit)'],
                                    'body' => ['type' => 'string','description' => 'Comment text (submit, mod)'],
                                    'id' => ['type' => 'string','description' => 'Comment id (mod, del, moderate)'],
                                    'parentId' => ['type' => 'string','nullable' => true],
                                    'guest' => ['type' => 'boolean','description' => 'Submit as guest (submit)'],
                                    'type' => ['type' => 'string','enum' => ['approve','reject'],'description' => 'For moderate']
                                ]
                            ]
                        ]
                    ]
                ],
                'responses' => [ '200'=>['description'=>'Success'],'201'=>['description'=>'Created'],'400'=>['description'=>'Bad Request'],'403'=>['description'=>'Forbidden'],'404'=>['description'=>'Not Found'],'500'=>['description'=>'Server Error'] ],
                'security' => [ ['bearerAuth'=>[]], [] ]
            ]
        ],
        '/form/' => [
            'post' => [
                'summary' => 'Contact form submit',
                'requestBody' => [
                    'required' => true,
                    'content' => [
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['email','body','subject'],
                                'properties' => [ 'action'=>['type'=>'string','example'=>'submit'],'email'=>['type'=>'string','format'=>'email'],'body'=>['type'=>'string'],'subject'=>['type'=>'string'] ]
                            ]
                        ]
                    ]
                ],
                'responses' => [ '201'=>['description'=>'Message saved'],'400'=>['description'=>'Bad Request'],'500'=>['description'=>'Server Error'] ]
            ]
        ],
        '/users/' => [
            'post' => [
                'summary' => 'Users API',
                'description' => 'action = login | register. For profile use GET with Bearer token.',
                'requestBody' => [ 'content' => [ 'application/json' => [ 'schema' => [ 'type'=>'object','properties'=>['action'=>['type'=>'string','enum'=>['login','register']],'email'=>['type'=>'string','format'=>'email'],'password'=>['type'=>'string'],'displayName'=>['type'=>'string'] ] ] ] ] ],
                'responses' => ['200'=>['description'=>'Success (login returns token and userInfo)'],'201'=>['description'=>'Registered'],'400'=>['description'=>'Bad Request']]
            ],
            'get' => [
                'summary' => 'User profile (requires Bearer token)',
                'parameters' => [ ['name'=>'action','in'=>'query','schema'=>['type'=>'string','example'=>'profile']] ],
                'responses' => ['200'=>['description'=>'User data'],'400'=>['description'=>'Invalid token']],
                'security' => [ ['bearerAuth'=>[]] ]
            ]
        ],
        '/conversations/' => [ 'post' => [ 'summary'=>'Conversations API', 'requestBody'=>['required'=>true,'content'=>['application/json'=>['schema'=>['type'=>'object','properties'=>['action'=>['type'=>'string','enum'=>['get','submit']],'threadId'=>['type'=>'string','nullable'=>true,'description'=>'Omit or null to start new thread'],'message'=>['type'=>'string']]]]]],'responses'=>['200'=>['description'=>'Success'],'201'=>['description'=>'Message sent'],'400'=>['description'=>'Bad Request'],'500'=>['description'=>'Server Error']] ] ]
    ],
    'components' => [ 'securitySchemes' => [ 'bearerAuth' => ['type'=>'http','scheme'=>'bearer','bearerFormat'=>'JWT','description'=>'JWT from /users/ login response'] ] ]
], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

// Serve requested format — default to JSON so browsers display it inline
$format = isset($_GET['format']) ? strtolower($_GET['format']) : 'yaml';
$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
if (strpos($uri, '.json') !== false) {
    $format = 'json';
}
if (strpos($uri, '.yaml') !== false || strpos($uri, '.yml') !== false) {
    $format = 'yaml';
}

if ($format === 'json') {
    if (getenv('APP_ENV') !== 'testing') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: inline; filename="openapi.json"');
    }
    echo $openapiJson;
    if (getenv('APP_ENV') !== 'testing') {
        exit;
    }
    return;
}

if (getenv('APP_ENV') !== 'testing') {
    header('Content-Type: application/x-yaml; charset=utf-8');
    header('Content-Disposition: inline; filename="openapi.yaml"');
}
echo $openapiYaml;
if (getenv('APP_ENV') !== 'testing') {
    exit;
}
