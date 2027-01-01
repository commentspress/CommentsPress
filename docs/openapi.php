<?php
if (!defined('APP_INIT')) { define('APP_INIT', true); }
require_once __DIR__ . '/../config/connections.php';
require_once __DIR__ . '/../library/functions.php';
require_once __DIR__ . '/../model/configuration-model.php';

if (getenv('APP_ENV') !== 'testing') {
    session_start(array('cookie_httponly' => true, 'cookie_samesite' => 'Lax'));
    if (!apiDocsOn()) {
        http_response_code(404);
        exit;
    }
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
  description: Comments, accounts, moderation, chat and the contact form.
  version: 1.0.0

servers:
  - url: {$docsServer}
    description: Relative to your deployment (e.g. http://localhost:8000)

paths:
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
                  user: { \$ref: '#/components/schemas/User' }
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
              required: [display_name, email, password]
              properties:
                display_name: { type: string }
                email: { type: string, format: email }
                password: { type: string, description: "8+ chars incl. upper, lower, number, symbol" }
      responses:
        '201': { description: "Created. confirm_email says whether a link to confirm the address was sent." }
        '409': { description: Email already exists }

  /api/v1/auth/confirmation:
    post:
      tags: [v1 auth]
      security: [{ bearerAuth: [] }]
      summary: Email the link that confirms the account's address again
      responses:
        '200': { description: "status is sent, or confirmed when nothing is left to do" }
        '400': { description: No site asks for a confirmed address }
        '401': { description: Unauthorized }
        '429': { description: Three emails an hour were sent already }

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
        '200':
          description: The account
          content:
            application/json:
              schema: { \$ref: '#/components/schemas/User' }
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
                  data: { type: array, items: { \$ref: '#/components/schemas/Comment' } }
                  meta:
                    type: object
                    properties:
                      total: { type: integer }
                      page: { type: integer }
                      per_page: { type: integer }
                      total_pages: { type: integer }
                  page_info:
                    type: object
                    properties:
                      exists: { type: boolean, description: False until the page has its first comment }
                      deleted_at: { type: string, nullable: true }
                      locked_comments: { type: boolean }
                      manual_pages: { type: boolean }
                      moderate_comments: { type: boolean }
                      unlimited_replies: { type: boolean }
    post:
      tags: [v1 comments]
      security: [{ bearerAuth: [] }]
      summary: Create a comment (optionally a reply via parent_id)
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
                parent_id: { type: string, nullable: true }
      responses:
        '201':
          description: The new comment, with `held` when it looks like spam
          content:
            application/json:
              schema: { \$ref: '#/components/schemas/Comment' }
        '403': { description: "Comments locked, the site is full, or the email address is not confirmed (email_unconfirmed)" }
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
        '200': { description: 'Paginated comment tree, with an ETag for visitors who are not signed in' }
        '304': { description: Nothing changed since the ETag in If-None-Match }
        '400': { description: No page name }
        '429': { description: Rate limited. Retry-After says for how many seconds }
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
                parent_id: { type: string, nullable: true }
      responses:
        '201':
          description: The new comment, with `held` when it looks like spam
          content:
            application/json:
              schema: { \$ref: '#/components/schemas/Comment' }
        '400': { description: No page name }
        '403': { description: "Comments locked, the site is full, or the email address is not confirmed (email_unconfirmed)" }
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
        '200':
          description: The edited comment. An approved one waits for review again
          content:
            application/json:
              schema: { \$ref: '#/components/schemas/Comment' }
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
                  comment_id: { type: string }
                  score: { type: integer }
                  your_vote: { type: integer }
        '403': { description: The email address is not confirmed (email_unconfirmed) }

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
        '403': { description: The email address is not confirmed (email_unconfirmed) }

  /api/v1/moderation/queue:
    get:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: List unapproved comments for the resolved client (moderator only)
      responses:
        '200':
          description: Comments waiting for review and rejected ones
          content:
            application/json:
              schema:
                type: object
                properties:
                  data: { type: array, items: { \$ref: '#/components/schemas/Comment' } }
                  meta: { type: object, properties: { total: { type: integer } } }
        '403': { description: Moderator access required }

  /api/v1/moderation/flagged:
    get:
      tags: [v1 moderation]
      security: [{ bearerAuth: [] }]
      summary: List flagged comments for the resolved client (moderator only)
      responses:
        '200':
          description: One entry per report, with the `flag_` fields
          content:
            application/json:
              schema:
                type: object
                properties:
                  data: { type: array, items: { \$ref: '#/components/schemas/Comment' } }
                  meta: { type: object, properties: { total: { type: integer } } }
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
        '201': { description: "{ thread_id }" }
    get:
      tags: [v1 chat]
      security: [{ bearerAuth: [] }]
      summary: List chat threads for the client (moderator only)
      responses:
        '200':
          description: Threads with their number of messages
          content:
            application/json:
              schema:
                type: object
                properties:
                  data:
                    type: array
                    items:
                      type: object
                      properties:
                        id: { type: string }
                        email: { type: string, nullable: true }
                        created_at: { type: string }
                        message_count: { type: integer }
                  meta: { type: object, properties: { total: { type: integer } } }
        '403': { description: Moderator access required }

  /api/v1/chat/threads/{id}:
    get:
      tags: [v1 chat]
      summary: Get a chat thread's messages
      parameters:
        - { name: id, in: path, required: true, schema: { type: string } }
      responses:
        '200':
          description: The thread
          content:
            application/json:
              schema:
                type: object
                properties:
                  thread_id: { type: string }
                  messages: { type: array, items: { \$ref: '#/components/schemas/Message' } }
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
        '201':
          description: All messages of the thread, and what the bot answered
          content:
            application/json:
              schema:
                type: object
                properties:
                  messages: { type: array, items: { \$ref: '#/components/schemas/Message' } }
                  bot_reply: { type: string, nullable: true }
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

components:
  schemas:
    Comment:
      type: object
      properties:
        id: { type: string }
        body: { type: string }
        parent_id: { type: string, nullable: true }
        display_name: { type: string }
        user_id: { type: string, description: "In a page's list only on your own comments" }
        approved: { type: boolean, nullable: true, description: "Null until someone reviews it. In a page's list only when the site reviews comments" }
        held: { type: boolean, description: Only in the answer to a new comment }
        created_at: { type: string }
        updated_at: { type: string }
        reviewed_at: { type: string, nullable: true }
        children: { type: array, items: { \$ref: '#/components/schemas/Comment' } }
        slug: { type: string, description: Page name, in the moderation lists }
        parent_body: { type: string, nullable: true, description: In the moderation queue }
        guest_email: { type: string, nullable: true, description: In the moderation queue }
        flag_id: { type: integer, description: In the flagged list }
        flag_type: { type: string, enum: [spam, offensive], description: In the flagged list }
        flag_message: { type: string, description: In the flagged list }
        flagged_at: { type: string, description: In the flagged list }
    User:
      type: object
      properties:
        id: { type: string }
        display_name: { type: string }
        email: { type: string }
        client_level: { type: integer, description: "1 reader, 2 admin, 3 superadmin" }
    Message:
      type: object
      properties:
        id: { type: integer }
        message: { type: string }
        from_moderator: { type: boolean, description: False for the visitor and the bot }
        created_at: { type: string }
  securitySchemes:
    bearerAuth:
      type: http
      scheme: bearer
      bearerFormat: JWT
      description: The `access_token` of /api/v1/auth/login
YAML;

if (getenv('APP_ENV') !== 'testing') {
    header('Content-Type: application/x-yaml; charset=utf-8');
    header('Content-Disposition: inline; filename="openapi.yaml"');
}
echo $openapiYaml;
if (getenv('APP_ENV') !== 'testing') {
    exit;
}
