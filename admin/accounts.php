<?php
/**
 * Admin pages: comments, messages, chats, pages, sites and roles.
 */
$post = function ($name) {
    return trim((string) filter_input(INPUT_POST, $name));
};

/** The settings a site form sends, over the ones the form does not show. */
$siteSettings = function (array $settings) use ($post) {
    foreach (array('anonymousComments', 'registeredEmailsSignIn', 'moderateComments', 'unlimitedReplies') as $key) {
        $settings[$key] = $post($key) !== '';
    }
    foreach (array('theme_colorBg', 'theme_colorText', 'theme_colorAccent', 'theme_mode', 'theme_avatarShape', 'customCss') as $key) {
        unset($settings[$key]);
        if ($post($key) !== '') {
            $settings[$key] = $post($key);
        }
    }
    return $settings;
};

switch ($action) {
    case 'moderate':
        include __DIR__ . '/../view/commentModeration.php';
        break;
    case 'moderateComment':
        $back = $post('from') === 'flagged' ? 'flagged' : 'moderate';
        try {
            if ($post('delete') !== '') {
                deleteUserComment($post('id'));
                $done = 'Comment deleted.';
            } elseif ($post('approve') !== '' || $post('reject') !== '') {
                $approve = $post('approve') !== '';
                moderateComment(array('id' => $post('id'), 'approved' => $approve ? 1 : 0));
                $done = $approve ? 'Comment approved.' : 'Comment rejected. Readers do not see it.';
            } else {
                admin_done('Choose what to do with the comment.', $back, true);
            }
        } catch (\Throwable $th) {
            error_log('CommentsPress moderation: ' . $th->getMessage());
            admin_done('The comment was not changed. Try again.', $back, true);
        }
        admin_done($done, $back);
        break;
    case 'deleteUpdatePage':
        try {
            if ($post('delete') !== '') {
                deletePage($post('id'));
                admin_done('Page deleted. Its comments are hidden until you restore it.', 'managePages');
            }
            updatePage(array('id' => $post('id'), 'slug' => $post('slug'), 'lockedComments' => $post('lockedComments') !== '' ? 1 : 0));
        } catch (\Throwable $th) {
            error_log('CommentsPress pages: ' . $th->getMessage());
            admin_done('The page was not saved. Another page may have that name.', 'managePages', true);
        }
        admin_done($post('slug') . ' saved.', 'managePages');
        break;
    case 'addPage':
        try {
            addPage($post('slug'), $post('lockedComments') !== '' ? 1 : 0, $adminClientId !== null ? $adminClientId : defaultClientId());
        } catch (\Throwable $th) {
            error_log('CommentsPress pages: ' . $th->getMessage());
            admin_done('The page was not added. It may exist already.', 'managePages', true);
        }
        admin_done($post('slug') . ' added.', 'managePages');
        break;
    case 'upgradeDb':
        $failed = '';
        try {
            foreach (migrator_run(acmeConnect(), migrator_dir()) as $result) {
                if ($result['status'] === 'error') {
                    $failed = $result['version'] . ': ' . $result['message'];
                }
            }
        } catch (\Throwable $th) {
            $failed = $th->getMessage();
        }
        if ($failed !== '') {
            admin_done('The database was not updated. ' . $failed, '', true);
        }
        admin_done('The database is up to date.', '');
        break;
    case 'clients':
        include __DIR__ . '/../view/clients.php';
        break;
    case 'createClient':
        $slug = $post('slug');
        if ($post('name') === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $slug)) {
            admin_done('The site was not added. It needs a name, and a short name of letters, numbers, - and _.', 'clients', true);
        }
        try {
            createClient($post('name'), $slug, $post('allowedOrigins') !== '' ? $post('allowedOrigins') : '*', $siteSettings(array()));
        } catch (\Throwable $th) {
            error_log('CommentsPress sites: ' . $th->getMessage());
            admin_done('The site was not added. The short name may be taken.', 'clients', true);
        }
        admin_done($post('name') . ' added.', 'clients');
        break;
    case 'saveClient':
        $site = getClientById($post('id'));
        if (!$site || $post('name') === '') {
            admin_done('The site was not saved. It needs a name.', 'clients', true);
        }
        updateClientRecord($site['id'], $post('name'), $post('allowedOrigins') !== '' ? $post('allowedOrigins') : '*', $siteSettings(clientDecodeSettings($site)));
        admin_done($post('name') . ' saved.', 'clients');
        break;
    case 'flagged':
        $flaggedComments = getFlaggedComments($adminClientId);
        include __DIR__ . '/../view/flaggedComments.php';
        break;
    case 'roles':
        include __DIR__ . '/../view/roles.php';
        break;
    case 'assignRole':
        $target = $post('email') !== '' ? getClient($post('email')) : null;
        if (!$target) {
            admin_done('Nobody has an account with that email. They need to create one first.', 'roles', true);
        }
        if (!getClientById($post('clientId')) || roleRank($post('role')) === 0 || $post('role') === 'superadmin') {
            admin_done('Choose a site and a role.', 'roles', true);
        }
        setUserClientRole($target['id'], $post('clientId'), $post('role'));
        admin_done($post('role') === 'user' ? $post('email') . ' has no role on that site now.' : $post('email') . ' is now ' . $post('role') . ' on that site.', 'roles');
        break;
    case 'blockAccount':
        $block = $post('unblock') === '';
        if (DEMO) {
            admin_done('Accounts cannot be blocked on the demo.', 'roles', true);
        }
        if (!setAccountBlocked($post('email'), $block)) {
            admin_done($block ? 'Nobody was blocked. Check the email address. A superadmin cannot be blocked.' : 'That account is not blocked.', 'roles', true);
        }
        admin_done($post('email') . ($block ? ' is blocked and signed out everywhere.' : ' can sign in again.'), 'roles');
        break;
    case 'conversations':
        $threadList = listThreads($adminClientId);
        $activeThreadId = (string) filter_input(INPUT_GET, 'threadId');
        $threadMessages = $activeThreadId !== '' ? getConversation($activeThreadId) : array();
        include __DIR__ . '/../view/conversations.php';
        break;
    case 'replyThread':
        if ($post('threadId') === '' || $post('message') === '') {
            admin_done('Write a reply first.', 'conversations', true);
        }
        sendMessage($post('threadId'), $post('message'), $_SESSION['clientData']['id']);
        admin_done('Reply sent.', 'conversations&threadId=' . urlencode($post('threadId')));
        break;
    case 'replyContact':
        if (!filter_var($post('email'), FILTER_VALIDATE_EMAIL) || $post('message') === '') {
            admin_done('Write a reply first.', 'contactForms', true);
        }
        try {
            // The reply is kept as a chat, whether or not the email gets through.
            $thread = startThread($adminClientId !== null ? $adminClientId : defaultClientId(), $post('email'));
            sendMessage($thread['lastId'], $post('message'), $_SESSION['clientData']['id']);
        } catch (\Throwable $th) {
            error_log('CommentsPress reply: ' . $th->getMessage());
            admin_done('The reply was not saved or sent. Try again.', 'contactForms', true);
        }
        $sent = false;
        try {
            $sent = sendEmail('Re: ' . $post('subject'), $post('email'), nl2br(htmlspecialchars($post('message'))));
        } catch (\Throwable $th) {
            error_log('CommentsPress reply: ' . $th->getMessage());
        }
        admin_done($sent ? 'Reply sent to ' . $post('email') . '.' : 'The reply is saved under Chats, but no email went out. Check the email settings.', 'contactForms', !$sent);
        break;
    case 'contactForms':
        include __DIR__ . '/../view/contactForms.php';
        break;
    case 'managePages':
        include __DIR__ . '/../view/managePages.php';
        break;
    default:
        include __DIR__ . '/../view/admin.php';
}
