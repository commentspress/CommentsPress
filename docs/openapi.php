<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../config/connections.php';
require_once __DIR__ . '/../library/functions.php';

if (getenv('APP_ENV') !== 'testing') {
    if (!IsLoggedInAndHasAccess()) {
        header('Location: /accounts/?action=login');
        exit;
    }
}

// Embedded OpenAPI YAML (moved from raw file to prevent direct access)
$openapiYaml = <<<"YAML"
openapi: 3.0.3
info:
  title: CommentsPress API
  description: Comments administration API – comments, users, contact form, conversations.
  version: 1.0.0

servers:
  - url: /
    description: Relative to your deployment (e.g. http://localhost:8000)

paths:
  /comments/:
    post:
      summary: Comments API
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
    'servers' => [ ['url' => '/', 'description' => 'Relative to your deployment (e.g. http://localhost:8000)'] ],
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
if (strpos($uri, '.json') !== false) $format = 'json';
if (strpos($uri, '.yaml') !== false || strpos($uri, '.yml') !== false) $format = 'yaml';

if ($format === 'json') {
    if (getenv('APP_ENV') !== 'testing') {
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: inline; filename="openapi.json"');
    }
    echo $openapiJson;
    if (getenv('APP_ENV') !== 'testing') exit;
    return;
}

if (getenv('APP_ENV') !== 'testing') {
    header('Content-Type: application/x-yaml; charset=utf-8');
    header('Content-Disposition: inline; filename="openapi.yaml"');
}
echo $openapiYaml;
if (getenv('APP_ENV') !== 'testing') exit;
return;

