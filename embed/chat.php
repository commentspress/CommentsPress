<?php
/**
 * Self-contained embeddable chat widget (loaded in an iframe by public/embed.js
 * with data-widget="chat"). Talks to /api/v1/chat/*, tenant-scoped by ?client=.
 *   /embed/chat.php?client=<slug>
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

$clientSlug = isset($_GET['client']) ? preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['client']) : '';
$client = false;
try {
    if ($clientSlug !== '' && function_exists('getClientBySlug')) {
        $client = getClientBySlug($clientSlug);
    }
    if (!$client && function_exists('getDefaultClient')) {
        $client = getDefaultClient();
        if ($client && isset($client['slug'])) {
            $clientSlug = $client['slug'];
        }
    }
} catch (\Throwable $e) {
    // clients table absent — widget still renders, API will resolve default
    $client = false;
}
// Restrict which sites may frame the chat widget.
embed_send_frame_headers($client);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Chat</title>
<link rel="stylesheet" href="<?php echo cp_url('embed/theme.css.php?client='); ?><?php echo htmlspecialchars(urlencode($clientSlug)); ?>">
<style>
  #cp-chat-log{max-height:360px;overflow:auto;}
  .cp-msg{padding:6px 0;border-bottom:1px solid var(--cp-border);}
  .cp-msg.cp-bot{color:var(--cp-muted);}
  .cp-row{display:flex;gap:6px;margin-top:8px;}
  .cp-row .cp-input{flex:1;}
</style>
</head>
<body>
<div id="cp-chat">
  <div id="cp-chat-log"></div>
  <div id="cp-chat-status" class="cp-muted"></div>
  <div class="cp-row">
    <textarea class="cp-input" id="cp-chat-text" rows="2" placeholder="Type a message…"></textarea>
    <button class="cp-btn" id="cp-chat-send">Send</button>
  </div>
</div>
<script>
(function () {
  var CFG = { client: <?php echo json_encode($clientSlug); ?>, api: <?php echo json_encode(cp_url('api')); ?> };
  var $ = function (id) { return document.getElementById(id); };
  var threadId = null, shown = 0, wait = 5000;

  function esc(s){return String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}

  function postHeight(){ if(window.parent!==window){window.parent.postMessage({type:'cp-embed-height',height:document.body.scrollHeight},'*');} }

  function api(method, path, body){
    var sep = path.indexOf('?')!==-1?'&':'?';
    return fetch(CFG.api+path+sep+'client='+encodeURIComponent(CFG.client),{
      method:method, headers:{'Content-Type':'application/json','X-Client-Slug':CFG.client},
      body: body?JSON.stringify(body):undefined
    }).then(function(r){return r.json().then(function(j){return {ok:r.ok,body:j};});});
  }

  function addMsg(text, isBot){
    var d=document.createElement('div');
    d.className='cp-msg'+(isBot?' cp-bot':'');
    d.textContent=text;
    $('cp-chat-log').appendChild(d);
    $('cp-chat-log').scrollTop=$('cp-chat-log').scrollHeight;
    postHeight();
  }

  function renderMessages(list){
    var log=$('cp-chat-log'); log.innerHTML='';
    (list||[]).forEach(function(m){
      var d=document.createElement('div');
      d.className='cp-msg'+(m.from_moderator?'':' cp-bot');
      d.textContent=m.message;
      log.appendChild(d);
    });
    log.scrollTop=log.scrollHeight; postHeight();
    shown=(list||[]).length; wait=5000;
  }

  // Ask for replies every 5 seconds, and less often the longer it stays quiet.
  function poll(){
    setTimeout(function(){
      if(!threadId || document.hidden){ poll(); return; }
      api('GET','/v1/chat/threads/'+encodeURIComponent(threadId)).then(function(res){
        wait=Math.min(wait+1000,30000);
        if(res.ok && res.body.messages.length>shown){ renderMessages(res.body.messages); }
      }).catch(function(){}).then(poll);
    }, wait);
  }

  function send(){
    var text=$('cp-chat-text').value.trim(); if(!text) return;
    $('cp-chat-text').value='';
    var go=function(){
      api('POST','/v1/chat/threads/'+encodeURIComponent(threadId)+'/messages',{message:text}).then(function(res){
        if(res.ok && res.body.messages){ renderMessages(res.body.messages); }
        else { $('cp-chat-status').textContent=(res.body&&res.body.error)?res.body.error.message:'Error sending.'; }
      });
    };
    if(threadId){ go(); }
    else { api('POST','/v1/chat/threads',{}).then(function(res){ if(res.ok){threadId=res.body.thread_id; go();} }); }
  }

  $('cp-chat-send').addEventListener('click', send);
  document.addEventListener('visibilitychange', function(){ wait=5000; });
  poll();
  // Show greeting if configured.
  api('GET','/v1/chat/config',null).then(function(res){
    if(res.ok && res.body.greeting){ addMsg(res.body.greeting, true); }
    if(res.ok && !res.body.enabled){ $('cp-chat-status').textContent='A team member will reply by email.'; }
  });
  setInterval(postHeight,1500);
})();
</script>
</body>
</html>
