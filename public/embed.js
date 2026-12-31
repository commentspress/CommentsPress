/*!
 * CommentsPress embed loader.
 *
 * Usage — drop this once where comments should appear:
 *   <div id="commentspress"></div>
 *   <script src="https://YOURHOST/public/embed.js"
 *           data-client="blog1"
 *           data-slug="my-article"
 *           data-host="https://YOURHOST"></script>
 *
 * data-slug is optional; it defaults to the path and query of the current page,
 * without tracking parameters such as utm_source.
 * data-host is optional; it defaults to where the script was loaded from,
 * including the folder when CommentsPress is installed in one.
 * data-css is optional: a stylesheet of your website for inside the frame, which
 * the CSS of the page does not reach.
 * The script injects an auto-resizing iframe pointing at /embed/comments.php.
 */
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script) {
    var all = document.getElementsByTagName('script');
    script = all[all.length - 1];
  }

  var data = script.dataset || {};
  var host = (data.host || script.src.replace(/[?#].*$/, '').replace(/\/public\/[^/]*$/, '')).replace(/\/+$/, '');
  var hostOrigin = new URL(host, location.href).origin;
  var client = data.client || 'default';
  // A link shared with a tracking parameter must open the page's own thread.
  var tracking = /^(utm_[^=]*|fbclid|gclid|gbraid|wbraid|dclid|msclkid|ttclid|twclid|yclid|igshid|mc_cid|mc_eid|_ga|_gl)(=|$)/i;
  var query = location.search.slice(1).split('&').filter(function (p) { return p && !tracking.test(p); }).join('&');
  var slug = data.slug || location.pathname + (query && '?' + query);
  var widget = (data.widget || 'comments').toLowerCase(); // 'comments' | 'chat'
  var targetId = data.target || (widget === 'chat' ? 'commentspress-chat' : 'commentspress');

  var mount = document.getElementById(targetId);
  if (!mount) {
    mount = document.createElement('div');
    mount.id = targetId;
    script.parentNode.insertBefore(mount, script);
  }

  var src = widget === 'chat'
    ? host + '/embed/chat.php?client=' + encodeURIComponent(client)
    : host + '/embed/comments.php?client=' + encodeURIComponent(client) + '&slug=' + encodeURIComponent(slug);
  if (data.css) { src += '&css=' + encodeURIComponent(new URL(data.css, location.href).href); }

  var iframe = document.createElement('iframe');
  // The server checks that data-css is from the website the frame is on.
  iframe.referrerPolicy = 'origin';
  iframe.src = src;
  iframe.title = 'Comments';
  iframe.setAttribute('scrolling', 'no');
  iframe.style.width = '100%';
  iframe.style.border = '0';
  iframe.style.overflow = 'hidden';
  iframe.style.minHeight = '200px';
  mount.innerHTML = '';
  mount.appendChild(iframe);

  // Auto-resize from height messages posted by the iframe page.
  window.addEventListener('message', function (ev) {
    if (ev.origin !== hostOrigin) { return; }
    var d = ev.data;
    if (d && d.type === 'cp-embed-height' && typeof d.height === 'number') {
      iframe.style.height = Math.max(200, d.height + 4) + 'px';
    }
  });
})();
