<?php
/**
 * Self-contained embeddable comments page (loaded in an iframe by public/embed.js).
 *   /embed/comments.php?client=<slug>&slug=<page-slug>
 *
 * Renders the nested thread and post box, talks to /api/v1 (tenant-scoped by the
 * ?client= slug), signs in via the M6 popup OAuth flow, and reports its height
 * to the parent window for auto-resize.
 */
define('APP_INIT', true);
$root = dirname(__DIR__);
$GLOBALS['root'] = $root . '/';

if (!file_exists($root . '/config/connections.php')) {
    http_response_code(503);
    echo 'CommentsPress is not configured.';
    exit;
}

require_once $root . '/config/connections.php';
require_once $root . '/library/functions.php';
require_once $root . '/model/configuration-model.php';
require_once $root . '/model/clients-model.php';
require_once $root . '/library/embed.php';
require_once $root . '/library/sso.php';

$clientSlug = isset($_GET['client']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['client']) : '';
$pageSlug = isset($_GET['slug']) ? (string) $_GET['slug'] : '';

$client = false;
try {
    $client = ($clientSlug !== '' && function_exists('getClientBySlug')) ? getClientBySlug($clientSlug) : false;
    if (!$client && function_exists('getDefaultClient')) {
        $client = getDefaultClient();
        if ($client && isset($client['slug'])) {
            $clientSlug = $client['slug'];
        }
    }
} catch (\Throwable $e) {
    $client = false; // clients table absent (pre-migration) — render with defaults
}

$providers = array();
if (function_exists('ssoEnabledProviders')) {
    $defs = sso_providers();
    foreach (ssoEnabledProviders($client) as $pid) {
        $providers[] = array('id' => $pid, 'label' => isset($defs[$pid]['label']) ? $defs[$pid]['label'] : ucfirst($pid));
    }
}

// Restrict which sites may frame this widget to the client's allowed origins.
embed_send_frame_headers($client);

// Data passed to the widget script.
$cfg = array(
    'client'    => $clientSlug,
    'slug'      => $pageSlug,
    'api'       => cp_url('api'),
    'login'     => cp_url('accounts/?action=login&popup=1'),
    'sso'       => cp_url('accounts/?action=oauth_start&mode=popup&provider='),
    'providers' => $providers,
    'anonymous' => function_exists('clientSettingBool') ? clientSettingBool($client, 'anonymousComments', false) : false,
);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Comments</title>
<link rel="stylesheet" href="<?php echo cp_url('embed/theme.css.php?client='); ?><?php echo htmlspecialchars(urlencode($clientSlug)); ?>">
</head>
<body>
<div id="cp-root">
  <div id="cp-auth"></div>
  <div id="cp-form" style="margin:10px 0;display:none;">
    <div id="cp-anon-fields" style="display:none;">
      <input class="cp-input" id="cp-name" type="text" placeholder="Your name" style="margin-bottom:6px;">
      <input class="cp-input" id="cp-email" type="email" placeholder="Your email (not shown)" style="margin-bottom:6px;">
    </div>
    <textarea class="cp-input" id="cp-text" rows="3" placeholder="Add a comment…"></textarea>
    <div style="margin-top:6px;"><button class="cp-btn" id="cp-post">Post comment</button></div>
  </div>
  <div id="cp-status" class="cp-muted"></div>
  <div id="cp-threads"></div>
</div>
<script>
(function () {
  var CFG = <?php echo json_encode($cfg); ?>;
  var TOKEN_KEY = 'cp_token_' + CFG.client;
  var $ = function (id) { return document.getElementById(id); };
  var token = null;
  try { token = localStorage.getItem(TOKEN_KEY); } catch (e) {}

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function postHeight() {
    var h = document.body.scrollHeight;
    if (window.parent !== window) {
      window.parent.postMessage({ type: 'cp-embed-height', height: h, slug: CFG.slug }, '*');
    }
  }

  function api(method, path, body) {
    var headers = { 'Content-Type': 'application/json', 'X-Client-Slug': CFG.client };
    if (token) { headers['Authorization'] = 'Bearer ' + token; }
    var sep = path.indexOf('?') !== -1 ? '&' : '?';
    return fetch(CFG.api + path + sep + 'client=' + encodeURIComponent(CFG.client), {
      method: method, headers: headers, body: body ? JSON.stringify(body) : undefined
    }).then(function (r) {
      if (r.status === 401 && token) { signOut(); }
      return r.json().then(function (j) { return { ok: r.ok, status: r.status, body: j }; });
    });
  }

  function renderComment(c) {
    var el = document.createElement('div');
    el.className = 'cp-comment';
    var voted = '';
    el.innerHTML =
      '<div><strong>' + esc(c.displayName || 'User') + '</strong> ' +
      '<span class="cp-muted">' + esc(c.created_at || '') + '</span></div>' +
      '<div>' + esc(c.commentText) + '</div>' +
      '<div class="cp-muted">' +
        (token ? '<a href="#" data-vote="1" data-id="' + esc(c.id) + '">▲</a> ' +
                 '<a href="#" data-vote="-1" data-id="' + esc(c.id) + '">▼</a> · ' +
                 '<a href="#" data-reply="' + esc(c.id) + '">reply</a>' : '') +
      '</div>' +
      '<div class="cp-reply" data-replybox="' + esc(c.id) + '"></div>';
    if (c.children && c.children.length) {
      var kids = document.createElement('div');
      kids.className = 'cp-children';
      c.children.forEach(function (k) { kids.appendChild(renderComment(k)); });
      el.appendChild(kids);
    }
    return el;
  }

  function bindActions() {
    $('cp-threads').addEventListener('click', function (ev) {
      var t = ev.target;
      if (t.dataset.vote) {
        ev.preventDefault();
        api('POST', '/v1/comments/' + encodeURIComponent(t.dataset.id) + '/vote', { value: parseInt(t.dataset.vote, 10) })
          .then(load);
      } else if (t.dataset.reply) {
        ev.preventDefault();
        showReply(t.dataset.reply);
      }
    });
  }

  function showReply(parentId) {
    var box = document.querySelector('[data-replybox="' + parentId + '"]');
    if (!box || box.firstChild) return;
    box.innerHTML = '<textarea class="cp-input" rows="2" placeholder="Reply…"></textarea>' +
                    '<div><button class="cp-btn">Reply</button></div>';
    box.querySelector('button').addEventListener('click', function () {
      var txt = box.querySelector('textarea').value.trim();
      if (!txt) return;
      api('POST', '/v1/pages/' + encodeURIComponent(CFG.slug) + '/comments', { body: txt, parentId: parentId }).then(function () {
        box.innerHTML = ''; load();
      });
    });
    postHeight();
  }

  function signOut() {
    token = null;
    try { localStorage.removeItem(TOKEN_KEY); } catch (x) {}
    renderAuth();
  }

  function renderAuth() {
    var a = $('cp-auth');
    if (token) {
      a.innerHTML = '<a href="#" id="cp-logout" class="cp-muted">Sign out</a>';
      $('cp-form').style.display = 'block';
      $('cp-logout').addEventListener('click', function (e) {
        e.preventDefault(); signOut();
      });
    } else {
      // Not signed in: offer the guest form when the client allows anonymous
      // comments, and signing in with a password or a configured provider.
      $('cp-form').style.display = CFG.anonymous ? 'block' : 'none';
      $('cp-anon-fields').style.display = CFG.anonymous ? 'block' : 'none';
      var html = '';
      if (CFG.anonymous) { html += '<span class="cp-muted">Comment as a guest, or sign in:</span> '; }
      html += '<button class="cp-btn cp-login" data-provider="">' + (CFG.anonymous ? 'Sign in' : 'Sign in to comment') + '</button> ';
      CFG.providers.forEach(function (p) {
        html += '<button class="cp-btn cp-login" data-provider="' + esc(p.id) + '">' + esc(p.label) + '</button> ';
      });
      a.innerHTML = html;
      Array.prototype.forEach.call(a.querySelectorAll('.cp-login'), function (btn) {
        btn.addEventListener('click', function () { openLogin(btn.dataset.provider); });
      });
    }
    postHeight();
  }

  function openLogin(provider) {
    var url = provider
      ? CFG.sso + encodeURIComponent(provider) + '&client=' + encodeURIComponent(CFG.client)
      : CFG.login;
    window.open(url, 'cp_login', 'width=520,height=640');
  }

  window.addEventListener('message', function (ev) {
    if (ev.origin !== location.origin) { return; }
    var d = ev.data;
    if (d && d.type === 'cp-sso' && d.ok && d.token) {
      token = d.token;
      try { localStorage.setItem(TOKEN_KEY, token); } catch (x) {}
      renderAuth(); load();
    }
  });

  function load() {
    api('GET', '/v1/pages/' + encodeURIComponent(CFG.slug) + '/comments?per_page=100').then(function (res) {
      var wrap = $('cp-threads');
      wrap.innerHTML = '';
      var list = (res.body && res.body.data) ? res.body.data : [];
      if (!list.length) { $('cp-status').textContent = 'No comments yet.'; }
      else { $('cp-status').textContent = ''; }
      list.forEach(function (c) { wrap.appendChild(renderComment(c)); });
      postHeight();
    }).catch(function () { $('cp-status').textContent = 'Could not load comments.'; });
  }

  $('cp-post').addEventListener('click', function () {
    var txt = $('cp-text').value.trim();
    if (!txt) return;
    var payload = { body: txt };
    if (!token && CFG.anonymous) {
      payload.name = $('cp-name').value.trim();
      payload.email = $('cp-email').value.trim();
      if (!payload.name || !payload.email) { $('cp-status').textContent = 'Name and email are required to comment as a guest.'; return; }
    }
    api('POST', '/v1/pages/' + encodeURIComponent(CFG.slug) + '/comments', payload).then(function (res) {
      if (res.ok) { $('cp-text').value = ''; load(); }
      else { $('cp-status').textContent = (res.body && res.body.error) ? res.body.error.message : 'Error posting.'; }
    });
  });

  bindActions();
  renderAuth();
  if (token) { api('GET', '/v1/me'); }  // signs out here when the sign-in has run out
  load();
  window.addEventListener('resize', postHeight);
  setInterval(postHeight, 1500);
})();
</script>
</body>
</html>
