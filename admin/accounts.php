<?php
/**
 * Admin accounts: pages, contact forms, comment moderation.
 */
if (isset($_SESSION['loggedin'])) {
    $clientId = $_SESSION['clientData']['id'];
    $reviewArray = isset($reviewArray) ? $reviewArray : getUserReviews($clientId);
}
switch ($action) {
    case 'moderate':
        include $GLOBALS['root'] . 'view/commentModeration.php';
        break;
    case 'moderateComment':
        $configInput = array();
        $configInput['id'] = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $approvedStatus = null;
        if (isset($_POST['approve'])) {
            $approvedStatus = 1;
        }
        if ($approvedStatus !== null) {
            $configInput['approved'] = $approvedStatus;
            try {
                $updateResult = moderateComment($configInput);
                $_SESSION['message'] = $updateResult
                    ? "<p class='notice'>Comment " . $configInput['id'] . " was moderated successfuly.</p>"
                    : "<p class='notice'>Error. Moderating comment " . $configInput['id'] . ".</p>";
            } catch (\Throwable $th) {
                $_SESSION['message'] = isset($th->errorInfo)
                    ? "<p class='notice'>Error. Moderating comment " . $configInput['id'] . ".<br/>" . json_encode($th->errorInfo) . "</p>"
                    : "<p class='notice'>Error. Moderating comment " . $configInput['id'] . ".</p>";
            }
        }
        include $GLOBALS['root'] . 'view/commentModeration.php';
        break;
    case 'deleteUpdatePage':
        $configInput = array();
        $configInput['id'] = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        if (isset($_POST['update'])) {
            $configInput['slug'] = filter_input(INPUT_POST, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            $configInput['lockedComments'] = filter_input(INPUT_POST, 'lockedComments', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
            try {
                $updateResult = updatePage($configInput);
                $_SESSION['message'] = $updateResult
                    ? "<p class='notice'>Page " . $configInput['id'] . " was updated successfuly.</p>"
                    : "<p class='notice'>Error. Updating page " . $configInput['id'] . ".</p>";
            } catch (\Throwable $th) {
                $_SESSION['message'] = isset($th->errorInfo)
                    ? "<p class='notice'>Error. Updating page " . $configInput['id'] . ".<br/>" . json_encode($th->errorInfo) . "</p>"
                    : "<p class='notice'>Error. Updating page " . $configInput['id'] . ".</p>";
                include $GLOBALS['root'] . 'view/managePages.php';
                exit;
            }
        } elseif (isset($_POST['delete'])) {
            $result = deletePage($configInput['id']);
            $_SESSION['message'] = ($result === 1 || $result === 0)
                ? "<p class='notice'>Page " . $configInput['id'] . " was deleted successfuly.</p>"
                : "<p class='notice'>Error. Deleting page " . $configInput['id'] . ".</p>";
        }
        include $GLOBALS['root'] . 'view/managePages.php';
        break;
    case 'addPage':
        $configInput = array();
        $configInput['slug'] = filter_input(INPUT_POST, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $configInput['lockedComments'] = filter_input(INPUT_POST, 'lockedComments', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        try {
            $updateResult = addPage($configInput['slug'], $configInput['lockedComments']);
            $_SESSION['message'] = $updateResult
                ? "<p class='notice'>Page " . $configInput['slug'] . " was added successfuly.</p>"
                : "<p class='notice'>Error. Adding page " . $configInput['slug'] . ".</p>";
        } catch (\Throwable $th) {
            $_SESSION['message'] = isset($th->errorInfo)
                ? "<p class='notice'>Error. Adding page " . $configInput['slug'] . ".<br/>" . json_encode($th->errorInfo) . "</p>"
                : "<p class='notice'>Error. Adding page " . $configInput['slug'] . ".</p>";
        }
        include $GLOBALS['root'] . 'view/managePages.php';
        break;
    case 'upgradeDb':
        try {
            $migrationResults = migrator_run(acmeConnect(), migrator_dir());
            $applied = array();
            $failed = array();
            foreach ($migrationResults as $mr) {
                if ($mr['status'] === 'error') {
                    $failed[] = $mr['version'] . ' (' . $mr['message'] . ')';
                } else {
                    $applied[] = $mr['version'] . '_' . $mr['name'] . ' [' . $mr['status'] . ']';
                }
            }
            if (!empty($failed)) {
                $_SESSION['message'] = "<p class='notice'>Database upgrade error on: " . htmlspecialchars(implode(', ', $failed)) . "</p>";
            } elseif (empty($applied)) {
                $_SESSION['message'] = "<p class='notice'>Database already up to date (version " . htmlspecialchars(migrator_current_version(acmeConnect()) ?: 'unknown') . ").</p>";
            } else {
                $_SESSION['message'] = "<p class='notice'>Database upgraded: " . htmlspecialchars(implode(', ', $applied)) . "</p>";
            }
        } catch (\Throwable $th) {
            $_SESSION['message'] = "<p class='notice'>Database upgrade failed: " . htmlspecialchars($th->getMessage()) . "</p>";
        }
        include $GLOBALS['root'] . 'view/admin.php';
        break;
    case 'clients':
        include $GLOBALS['root'] . 'view/clients.php';
        break;
    case 'createClient':
        $name = filter_input(INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $slug = filter_input(INPUT_POST, 'slug', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $origins = filter_input(INPUT_POST, 'allowedOrigins', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?: '*';
        $settings = array(
            'anonymousComments' => filter_input(INPUT_POST, 'anonymousComments') ? true : false,
            'moderateComments'  => filter_input(INPUT_POST, 'moderateComments') ? true : false,
            'unlimitedReplies'  => filter_input(INPUT_POST, 'unlimitedReplies') ? true : false,
        );
        // Optional embed theme tokens (see library/embed.php).
        foreach (array('theme_colorBg', 'theme_colorText', 'theme_colorAccent', 'theme_mode', 'theme_avatarShape') as $themeKey) {
            $tv = filter_input(INPUT_POST, $themeKey, FILTER_SANITIZE_SPECIAL_CHARS);
            if ($tv !== null && $tv !== '') {
                $settings[$themeKey] = $tv;
            }
        }
        $customCss = filter_input(INPUT_POST, 'customCss', FILTER_UNSAFE_RAW);
        if ($customCss !== null && $customCss !== '') {
            $settings['customCss'] = $customCss;
        }
        if (empty($name) || empty($slug)) {
            $_SESSION['message'] = "<p class='notice'>Client name and slug are required.</p>";
        } else {
            try {
                $newClient = createClient($name, $slug, $origins, $settings);
                $_SESSION['message'] = $newClient
                    ? "<p class='notice'>Client '" . htmlspecialchars($name) . "' created. API key: <code>" . htmlspecialchars($newClient['apiKey']) . "</code> (store it now).</p>"
                    : "<p class='notice'>Error creating client.</p>";
            } catch (\Throwable $th) {
                $_SESSION['message'] = "<p class='notice'>Error creating client: " . htmlspecialchars($th->getMessage()) . "</p>";
            }
        }
        include $GLOBALS['root'] . 'view/clients.php';
        break;
    case 'flagged':
        $flaggedComments = getFlaggedComments();
        include $GLOBALS['root'] . 'view/flaggedComments.php';
        break;
    case 'roles':
        include $GLOBALS['root'] . 'view/roles.php';
        break;
    case 'assignRole':
        // Superadmin only (global clientLevel 3).
        if ((int) $_SESSION['clientData']['clientLevel'] < 3) {
            $_SESSION['message'] = "<p class='notice'>Only a superadmin can assign roles.</p>";
            include $GLOBALS['root'] . 'view/roles.php';
            break;
        }
        $roleEmail = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $roleClientId = filter_input(INPUT_POST, 'clientId', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $roleName = filter_input(INPUT_POST, 'role', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        try {
            $targetUser = $roleEmail ? getClient($roleEmail) : null;
            if (!$targetUser || !isset($targetUser['id'])) {
                $_SESSION['message'] = "<p class='notice'>No user found for that email.</p>";
            } elseif (empty($roleClientId)) {
                $_SESSION['message'] = "<p class='notice'>A client is required.</p>";
            } else {
                setUserClientRole($targetUser['id'], $roleClientId, $roleName);
                $_SESSION['message'] = "<p class='notice'>Role '" . htmlspecialchars($roleName) . "' assigned to " . htmlspecialchars($roleEmail) . ".</p>";
            }
        } catch (\Throwable $th) {
            $_SESSION['message'] = "<p class='notice'>Error assigning role: " . htmlspecialchars($th->getMessage()) . "</p>";
        }
        include $GLOBALS['root'] . 'view/roles.php';
        break;
    case 'conversations':
        $threadList = function_exists('listThreads') ? listThreads() : array();
        $activeThreadId = filter_input(INPUT_GET, 'threadId', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $threadMessages = ($activeThreadId && function_exists('getConversation')) ? getConversation($activeThreadId) : array();
        include $GLOBALS['root'] . 'view/conversations.php';
        break;
    case 'replyThread':
        $activeThreadId = filter_input(INPUT_POST, 'threadId', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $reply = filter_input(INPUT_POST, 'message', FILTER_UNSAFE_RAW);
        if ($activeThreadId && $reply !== null && trim($reply) !== '') {
            $agentId = isset($_SESSION['clientData']['id']) ? $_SESSION['clientData']['id'] : null;
            sendMessage($activeThreadId, trim($reply), $agentId);
            $_SESSION['message'] = "<p class='notice'>Reply sent.</p>";
        }
        $threadList = function_exists('listThreads') ? listThreads() : array();
        $threadMessages = ($activeThreadId && function_exists('getConversation')) ? getConversation($activeThreadId) : array();
        include $GLOBALS['root'] . 'view/conversations.php';
        break;
    case 'replyContact':
        $toEmail = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
        $subject = filter_input(INPUT_POST, 'subject', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
        $reply = filter_input(INPUT_POST, 'message', FILTER_UNSAFE_RAW);
        if ($toEmail && filter_var($toEmail, FILTER_VALIDATE_EMAIL) && $reply !== null && trim($reply) !== '') {
            $agentId = isset($_SESSION['clientData']['id']) ? $_SESSION['clientData']['id'] : null;
            $scopeClientId = isset($_SESSION['adminClientId']) ? $_SESSION['adminClientId'] : null;
            try {
                // Start a conversation thread with the submitter and record the reply.
                $thread = startThread($scopeClientId, $toEmail);
                if (isset($thread['lastId'])) {
                    sendMessage($thread['lastId'], trim($reply), $agentId);
                }
                // Email the submitter (best-effort).
                if (function_exists('sendEmail')) {
                    try {
                        sendEmail('Re: ' . ($subject ?: 'your message'), $toEmail, trim($reply));
                    } catch (\Throwable $mailEx) {
                        // ignore mail failure; the thread is still recorded
                    }
                }
                $_SESSION['message'] = "<p class='notice'>Reply sent to " . htmlspecialchars($toEmail) . " and saved as a conversation.</p>";
            } catch (\Throwable $th) {
                $_SESSION['message'] = "<p class='notice'>Could not send reply: " . htmlspecialchars($th->getMessage()) . "</p>";
            }
        } else {
            $_SESSION['message'] = "<p class='notice'>A valid recipient and message are required.</p>";
        }
        include $GLOBALS['root'] . 'view/contactForms.php';
        break;
    case 'contactForms':
        include $GLOBALS['root'] . 'view/contactForms.php';
        break;
    case 'managePages':
        include $GLOBALS['root'] . 'view/managePages.php';
        break;
    default:
        include $GLOBALS['root'] . 'view/admin.php';
}
