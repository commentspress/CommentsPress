<?php
if (!defined('APP_INIT')) {
  require_once '../library/defaultRouting.php';
}
require_once __DIR__ . '/configuration-model.php';
// accounts model for site visitors


// Get client data based on an email address
function getClient($clientEmail)
{
    $db = acmeConnect();
    $sql = 'SELECT id, displayName AS "displayName", email, clientLevel AS "clientLevel", password FROM users WHERE email = :email';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':email', $clientEmail, PDO::PARAM_STR);
    $stmt->execute();
    $clientData = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $clientData;
}


/**
 * Sign a user in to the web pages.
 *
 * @param array $client row from getClient()
 * @param bool  $viaSso signed in through a provider, so no password was typed
 */
function startUserSession(array $client, $viaSso = false)
{
    session_regenerate_id(true);
    $_SESSION['loggedin'] = true;
    $_SESSION['viaSso'] = $viaSso;
    $_SESSION['passwordStamp'] = passwordStamp($client['password']);
    unset($client['password']);
    $_SESSION['clientData'] = $client;
}

/**
 * Re-read the signed-in user, so a changed password or level takes effect at
 * the next page instead of when the session ends.
 */
function refreshUserSession()
{
    if (!isset($_SESSION['loggedin'])) {
        return;
    }
    $email = isset($_SESSION['clientData']['email']) ? $_SESSION['clientData']['email'] : '';
    $client = $email !== '' ? getClient($email) : null;
    $stamp = isset($_SESSION['passwordStamp']) ? $_SESSION['passwordStamp'] : null;
    if (!$client || !passwordStampMatches($stamp, $client['password'])) {
        unset($_SESSION['loggedin'], $_SESSION['clientData'], $_SESSION['passwordStamp'], $_SESSION['adminClientId']);
        return;
    }
    unset($client['password']);
    $_SESSION['clientData'] = $client;
}

/** @param array|false|null $client row from getClient() */
function accountBlocked($client)
{
    return isset($client['password'][0]) && $client['password'][0] === '!';
}

/**
 * Block or unblock an account. A ! before the stored hash makes every password
 * wrong, and ends the sessions and tokens that carry a mark of the hash.
 *
 * @return bool false for superadmins, who cannot be blocked, and when nothing had to change
 */
function setAccountBlocked($email, $blocked)
{
    $client = getClient($email);
    if (!$client || (int) $client['clientLevel'] >= 3 || accountBlocked($client) === $blocked) {
        return false;
    }
    return updatePassword($blocked ? '!' . $client['password'] : substr($client['password'], 1), $client['id']) === 1;
}

/** Blocked accounts by name. Guests have a lone ! and are left out. */
function listBlockedAccounts()
{
    return acmeConnect()->query("SELECT email, displayName AS \"displayName\" FROM users WHERE password LIKE '!_%' ORDER BY displayName, email")
        ->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * get images related to a product
 */
function getClientReviews($clientId)
{
    $db = acmeConnect();
    $sql = '
    SELECT reviewId, reviewText, reviewDate, inventory.invName as invName, clientId FROM reviews JOIN inventory ON reviews.invId = inventory.invId WHERE clientId = :clientId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_STR);
    $stmt->execute();
    $imageArray = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $imageArray;
}

/**
 * check if the email is the same one as the current client id
 */
function checkUpdateExistingEmail($clientId, $clientEmail)
{
    $db = acmeConnect();
    $sql = 'SELECT email FROM users WHERE email = :email and id = :clientId';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':email', $clientEmail, PDO::PARAM_STR);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_STR);
    $stmt->execute();
    $matchEmail = $stmt->fetch(PDO::FETCH_NUM);
    $stmt->closeCursor();
    if (empty($matchEmail)) {
        return 0;
    } else {
        return 1;
    }
}

//new function will handle site registrations
// Check for an existing email address
function checkExistingEmail($clientEmail)
{
    $db = acmeConnect();
    $sql = 'SELECT email FROM users WHERE email = :email';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(':email', $clientEmail, PDO::PARAM_STR);
    $stmt->execute();
    $matchEmail = $stmt->fetch(PDO::FETCH_NUM);
    $stmt->closeCursor();
    if (empty($matchEmail)) {
        return 0;
    } else {
        return 1;
    }
}


/** @param bool $confirmed whether the address is known to be theirs */
function regClient($clientEmail, $clientDisplayName, $hashedPassword, $confirmed = false)
{
    // Create a connection object using the acme connection function
    // echo 'test2';
    // exit();
    $db = acmeConnect();
    // echo 'test';
    // exit();
    // The database does not fill in the id.
    $id = generateUuid();
    $sql = 'INSERT INTO users (id, email, displayName, password, emailConfirmed)
        VALUES (:id, :clientEmail, :clientDisplayName, :clientPassword, :confirmed)';
    // Create the prepared statement using the acme connection
    $stmt = $db->prepare($sql);
    // The next four lines replace the placeholders in the SQL
    // statement with the actual values in the variables
    // and tells the database the type of data it is
    $stmt->bindValue(':id', $id, PDO::PARAM_STR);
    $stmt->bindValue(':clientDisplayName', $clientDisplayName, PDO::PARAM_STR);
    $stmt->bindValue(':clientEmail', $clientEmail, PDO::PARAM_STR);
    $stmt->bindValue(':clientPassword', $hashedPassword, PDO::PARAM_STR);
    $stmt->bindValue(':confirmed', $confirmed ? 1 : 0, PDO::PARAM_INT);
    // Insert the data
    $stmt->execute();
    // Ask how many rows changed as a result of our insert
    $rowsChanged = $stmt->rowCount();
    // Close the database interaction
    $stmt->closeCursor();
    // Return the indication of success (rows changed)
    return $rowsChanged;
}

/**
 * Whether the account showed that its email address is its own. Accounts from
 * before this was asked, and the admin of an install, have NULL and count as confirmed.
 */
function emailConfirmed($clientId)
{
    $stmt = acmeConnect()->prepare('SELECT COUNT(*) FROM users WHERE id = :id AND (emailConfirmed IS NULL OR emailConfirmed <> 0)');
    $stmt->execute(array(':id' => $clientId));
    $confirmed = (int) $stmt->fetchColumn() === 1;
    $stmt->closeCursor();
    return $confirmed;
}

function setEmailConfirmed($clientId)
{
    acmeConnect()->prepare('UPDATE users SET emailConfirmed = 1 WHERE id = :id')->execute(array(':id' => $clientId));
}

/**
 * update client info
 */
function updateClient(
    $clientDisplayName,
    $clientId
) {
    // Create a connection
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = 'UPDATE users SET displayName = :clientDisplayName WHERE id = :clientId';
    $stmt = $db->prepare($sql);

    $stmt->bindValue(':clientDisplayName', $clientDisplayName, PDO::PARAM_STR);
    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    commentsChanged();
    return $rowsChanged;
}

/**
 * update client password
 */
/**
 * Create an account nobody knows the password of, and return its row, or null
 * when it could not be saved.
 */
function createUserWithRandomPassword($email, $displayName)
{
    $hashedPassword = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
    return regClient($email, $displayName, $hashedPassword, true) === 1 ? getClient($email) : null;
}

/**
 * Find user by email or create one (e.g. for SSO). New users get a random password and clientLevel 1.
 * @param string $email
 * @param string $displayName
 * @param string|null $displayImageUrl
 * @return array|null Client data (id, displayName, email, clientLevel) or null on failure
 */
function findOrCreateUserByEmail($email, $displayName, $displayImageUrl = null)
{
    $email = filter_var($email, FILTER_SANITIZE_EMAIL);
    if (empty($email) || empty($displayName)) {
        return null;
    }
    $existing = getClient($email);
    $client = $existing ?: createUserWithRandomPassword($email, $displayName);
    if (!$client) {
        return null;
    }
    array_pop($client);
    if ($existing && $displayImageUrl !== null && isset($client['displayImageUrl'])) {
        $client['displayImageUrl'] = $displayImageUrl;
    }
    return $client;
}

/**
 * The account with this address, whatever its capitals, or null. Guests have
 * none, so an address only they typed is not found.
 */
function findAccountByEmail($email)
{
    $db = acmeConnect();
    $stmt = $db->prepare('SELECT id, email, clientLevel AS "clientLevel" FROM users WHERE LOWER(email) = :email');
    $stmt->execute(array(':email' => strtolower(trim((string) $email))));
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
    return $row ? $row : null;
}

/**
 * The id a guest's comments are saved under: the same for the same name and
 * address, and never that of an account. The row's own address is made up and
 * its password matches nothing, so nobody can sign in as a guest.
 */
function findOrCreateGuest($email, $displayName)
{
    $address = 'guest-' . substr(hash_hmac('sha256', strtolower($email) . "\n" . $displayName, SECRET), 0, 32) . '@guest.invalid';
    $guest = getClient($address);
    if ($guest) {
        return $guest['id'];
    }
    $id = generateUuid();
    $db = acmeConnect();
    $db->prepare('INSERT INTO users (id, email, displayName, password, guestEmail) VALUES (:id, :address, :name, :password, :email)')
        ->execute(array(':id' => $id, ':address' => $address, ':name' => $displayName, ':password' => '!', ':email' => $email));
    return $id;
}

function updatePassword(
    $clientPassword,
    $clientId
) {
    // Create a connection
    $db = acmeConnect();
    // The SQL statement to be used with the database
    $sql = 'UPDATE users SET password = :clientPassword WHERE id = :clientId';
    $stmt = $db->prepare($sql);

    $stmt->bindValue(':clientId', $clientId, PDO::PARAM_STR);

    $stmt->bindValue(':clientPassword', $clientPassword, PDO::PARAM_STR);
    $stmt->execute();
    $rowsChanged = $stmt->rowCount();
    $stmt->closeCursor();
    return $rowsChanged;
}
