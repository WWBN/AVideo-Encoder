<?php
// php tests/streamer-auth-renewal-regression.php [encoder root]
// Exercise renewal with in-memory persistence and a controlled streamer response.
if (PHP_SAPI !== 'cli') { exit(1); }
require_once __DIR__ . '/streamer-password-database.php';
$global = ['tablesPrefix' => '', 'mysqli' => new StreamerPasswordDatabase()];
class ObjectYPT
{
    public static $rows = [];
    public static $beforeLoad;
    public function __construct($id) { $this->load($id); }
    protected function load($id)
    {
        if (self::$beforeLoad) { call_user_func(self::$beforeLoad, $id); }
        if (!isset(self::$rows[$id])) { return false; }
        foreach (self::$rows[$id] as $key => $value) { $this->$key = $value; }
        return true;
    }
}
class Configuration
{
    public static $version = '8.2';
    public function getVersion() { return self::$version; }
}
require_once rtrim($argv[1] ?? dirname(__DIR__), '/\\') . '/objects/Streamer.php';
class AuthFixture extends Streamer
{
    public static $reply;
    public static $requests = [];
    public static $writes = 0;
    protected function requestAuthentication($credential, $encoded)
    {
        self::$requests[] = [$this->getUser(), $this->getSiteURL(), $credential, $encoded];
        return self::$reply;
    }
    public function save()
    {
        self::$writes++;
        ObjectYPT::$rows[$this->id] = get_object_vars($this);
        return $this->id;
    }
}
function _error_log($message) { $GLOBALS['authLog'][] = $message; }
function authExpect($condition, $message)
{
    if (!$condition) { throw new RuntimeException($message); }
    echo "PASS: {$message}\n";
}
ObjectYPT::$rows = [
    1 => ['id' => 1, 'user' => 'alice', 'siteURL' => 'https://one.example/', 'pass' => 'old-token'],
    2 => ['id' => 2, 'user' => 'bob', 'siteURL' => 'https://two.example/', 'pass' => 'other-token']
];
$_SESSION = ['login' => (object) ['isAdmin' => true, 'streamers_id' => 99]];
$sessionBefore = serialize($_SESSION);
try {
    AuthFixture::$reply = (object) ['isLogged' => false];
    $result = (new AuthFixture(1))->refreshAuthentication();
    authExpect(!empty($result['authentication_required']) && $result['account'] === 'alice', 'expired credential requests the correct account password');
    authExpect(AuthFixture::$requests[0] === ['alice', 'https://one.example/', 'old-token', true], 'preflight authenticates only to the saved streamer');
    authExpect(AuthFixture::$writes === 0 && $global['mysqli']->updates === 0, 'failed authentication does not change saved credentials');
    $result = (new AuthFixture(1))->refreshAuthentication('wrong-password');
    authExpect($result['error'] && !empty($result['authentication_required']), 'incorrect password keeps renewal available');
    authExpect(strpos(json_encode($result), 'wrong-password') === false, 'response never echoes the submitted password');

    foreach ([false, (object) ['unrelated' => true]] as $reply) {
        AuthFixture::$reply = $reply;
        $result = (new AuthFixture(1))->refreshAuthentication();
        authExpect($result['error'] && empty($result['authentication_required']), 'network or malformed response is not presented as an expired password');
    }
    AuthFixture::$reply = (object) ['isLogged' => true, 'canUpload' => false, 'user' => 'alice', 'pass' => 'new-token'];
    authExpect((new AuthFixture(1))->refreshAuthentication()['error'], 'authenticated account still needs upload permission');
    AuthFixture::$reply->canUpload = true;
    AuthFixture::$reply->user = 'bob';
    authExpect((new AuthFixture(1))->refreshAuthentication()['error'], 'another account cannot replace this account credentials');
    AuthFixture::$reply->user = 'alice';
    AuthFixture::$reply->pass = ['invalid'];
    authExpect((new AuthFixture(1))->refreshAuthentication()['error'] && ObjectYPT::$rows[1]['pass'] === 'old-token',
        'a non-string response cannot become a stored password');
    AuthFixture::$reply->pass = 'new-token';
    $result = (new AuthFixture(1))->refreshAuthentication('new-password');
    authExpect(!$result['error'] && ObjectYPT::$rows[1]['pass'] === 'new-token', 'successful login stores the site-issued credential');
    authExpect(end(AuthFixture::$requests) === ['alice', 'https://one.example/', 'new-password', false], 'submitted password uses normal unencoded login');
    authExpect(strpos(json_encode(ObjectYPT::$rows), 'new-password') === false, 'raw password is never persisted');
    authExpect(ObjectYPT::$rows[2]['pass'] === 'other-token', 'renewing one streamer leaves other streamers unchanged');
    authExpect(serialize($_SESSION) === $sessionBefore, 'renewal preserves the encoder admin session');
    authExpect(strpos(json_encode($result), 'new-token') === false, 'site-issued credential is not returned to the browser');

    $db = $global['mysqli'];
    authExpect($db->updates === 1 && AuthFixture::$writes === 0, 'one password update without saving the whole row');
    $fixture = new AuthFixture(1);
    authExpect(!$fixture->replacePass('new-token', 'new-token'), 'an unchanged credential is not a successful write');
    authExpect(!$fixture->refreshAuthentication()['error'] && !$fixture->refreshAuthentication('typed')['error'],
        'an already current credential still authenticates');
    ObjectYPT::$rows[1]['pass'] = 'New-token';
    authExpect(!$fixture->replacePass('new-token', 'late') && ObjectYPT::$rows[1]['pass'] === 'New-token',
        'a case-only credential change prevents a stale write');
    AuthFixture::$reply->pass = 'renewed';
    $fixture = new AuthFixture(1);
    $db->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['pass'] = 'concurrent'; };
    authExpect(!$fixture->refreshAuthentication()['error'] && $fixture->getPass() === 'concurrent'
        && ObjectYPT::$rows[1]['pass'] === 'concurrent', 'a concurrent renewal wins and refreshes the object');
    $db->beforeRead = null;
    $fixture = new AuthFixture(1);
    ObjectYPT::$rows[1]['pass'] = 'changed-before-reload';
    authExpect(!$fixture->refreshAuthentication('typed')['error'] && ObjectYPT::$rows[1]['pass'] === 'renewed',
        'a typed password replaces the value read after authentication');
    $db->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['pass'] = 'last-job-write'; };
    AuthFixture::$reply->pass = 'from-typed-login';
    authExpect(!$fixture->refreshAuthentication('typed')['error'] && ObjectYPT::$rows[1]['pass'] === 'from-typed-login',
        'a typed password replaces a job renewal just before the read');
    $db->beforeRead = null;
    $original = ObjectYPT::$rows[1];
    foreach (['pass', 'user', 'siteURL'] as $field) {
        $db->afterRead = static function ($id) use ($field) { ObjectYPT::$rows[$id][$field] = 'other'; };
        $fixture = new AuthFixture(1);
        authExpect(!$fixture->replacePass($original['pass'], 'late')
            && ObjectYPT::$rows[1] === array_replace($original, [$field => 'other']),
            "a job preserves a concurrent change to $field after the read");
        ObjectYPT::$rows[1] = $original;
        $changed = $fixture->replacePass($original['pass'], 'typed-renewal', true);
        authExpect($changed === ($field === 'pass')
            && ObjectYPT::$rows[1]['pass'] === ($field === 'pass' ? 'typed-renewal' : $original['pass']),
            "a typed login can replace only a password change after the read ($field)");
        ObjectYPT::$rows[1] = $original;
    }
    // Every write attempt can meet another job renewal, so a typed login must not depend on the previous password.
    $renewals = 0;
    $db->afterRead = static function ($id) use (&$renewals) { ObjectYPT::$rows[$id]['pass'] = 'job-' . ++$renewals; };
    authExpect((new AuthFixture(1))->replacePass($original['pass'], 'typed-renewal', true) && $renewals === 1
        && ObjectYPT::$rows[1]['pass'] === 'typed-renewal', 'a typed login is stored at once despite repeated job renewals');
    ObjectYPT::$rows[1] = $original;
    $db->afterRead = null;
    // The connection and the columns can use different charsets, and user names can have accents.
    ObjectYPT::$rows[1]['user'] = AuthFixture::$reply->user = 'joão';
    AuthFixture::$reply->pass = 'accented';
    authExpect(!(new AuthFixture(1))->refreshAuthentication()['error'] && ObjectYPT::$rows[1]['pass'] === 'accented',
        'an account with a non-ASCII user name renews its credential');
    // A latin1 result cannot represent this name. Both reads see '?' even though the column stores the full name.
    ObjectYPT::$rows[1]['user'] = '李';
    $fixture = new AuthFixture(1);
    $fixture->setUser('?');
    $db->latin1Results = true;
    authExpect($fixture->replacePass('accented', 'current') && ObjectYPT::$rows[1]['user'] === '李',
        'renewal compares the row in the same result charset as the original read');
    $db->latin1Results = false;
    $fixture = new AuthFixture(1);
    foreach (['read', 'prepare', 'bind', 'execute', 'exception', 'no change'] as $failure) {
        $db->failure = $failure;
        authExpect(!$fixture->replacePass('current', 'not-committed')
            && $fixture->getPass() === 'current' && ObjectYPT::$rows[1]['pass'] === 'current',
            "a failed write ($failure) does not change the credential");
    }
    $db->failure = null;
    authExpect(!empty($authLog) && strpos(implode('', $authLog), 'not-committed') === false, 'a database error does not log the new password');
    ObjectYPT::$rows[1]['user'] = AuthFixture::$reply->user = 'alice';
    ObjectYPT::$rows[1]['pass'] = 'renewed';
    foreach (['user', 'siteURL'] as $field) {
        $original = ObjectYPT::$rows[1];
        AuthFixture::$reply->pass = 'next';
        $db->beforeRead = static function ($id) use ($field) { ObjectYPT::$rows[$id][$field] = 'changed'; };
        authExpect((new AuthFixture(1))->refreshAuthentication()['error'] && ObjectYPT::$rows[1]['pass'] === 'renewed',
            "a change to $field at update time prevents renewal");
        $db->beforeRead = static function ($id) use ($field) {
            ObjectYPT::$rows[$id][$field] = 'changed';
            ObjectYPT::$rows[$id]['pass'] = 'different-account';
        };
        ObjectYPT::$rows[1] = $original;
        authExpect((new AuthFixture(1))->refreshAuthentication()['error'], "a different $field is not a concurrent renewal");
        ObjectYPT::$rows[1] = $original;
    }
    $db->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['user'] = 'another-user'; };
    authExpect((new AuthFixture(1))->refreshAuthentication('typed')['error'] && ObjectYPT::$rows[1]['pass'] === 'renewed',
        'typed login still requires the same account');
    ObjectYPT::$rows[1] = $original;
    $db->beforeRead = static function ($id) { ObjectYPT::$rows[$id]['pass'] = ''; };
    authExpect((new AuthFixture(1))->refreshAuthentication()['error'], 'clearing the credential is not a concurrent renewal');
    $db->beforeRead = null;
    ObjectYPT::$rows[1]['pass'] = 'renewed';
    $global['forceStreamerSiteURL'] = 'https://forced.example/';
    $fixture = new AuthFixture(1);
    ObjectYPT::$rows[1]['siteURL'] = 'https://other.example/';
    authExpect($fixture->refreshAuthentication('typed')['error'] && ObjectYPT::$rows[1]['pass'] === 'renewed',
        'a forced destination does not hide a change to the stored site during revalidation');
    ObjectYPT::$rows[1]['siteURL'] = 'https://one.example/';
    unset($global['forceStreamerSiteURL']);
    Configuration::$version = '3.9';
    $fixture = new AuthFixture(1);
    authExpect($fixture->replacePass('renewed', str_repeat('a', 60)) && $fixture->getPass() === str_repeat('a', 45)
        && $fixture->getPass() === ObjectYPT::$rows[1]['pass'], 'legacy columns keep their original length');
    Configuration::$version = '8.2';
    $fixture = new AuthFixture(1);
    $writes = AuthFixture::$writes;
    $updates = $db->updates;
    ObjectYPT::$beforeLoad = function($id) { ObjectYPT::$rows[$id]['siteURL'] = 'https://changed.example/'; };
    authExpect($fixture->refreshAuthentication()['error'] && AuthFixture::$writes === $writes && $db->updates === $updates, 'concurrent streamer reassignment prevents credential overwrite');
} catch (Throwable $error) {
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . "\n");
    exit(1);
}
