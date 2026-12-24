<?php
// Shared database double for Streamer::replacePass(). It has no transaction methods on purpose: the
// password is stored by one conditional UPDATE. Another writer can finish before the read or after it.
class StreamerPasswordDatabase
{
    public $updates = 0;
    public $beforeRead;
    public $afterRead;
    public $latin1Results = false;
    public $failure;

    private const ACCOUNT = "CONCAT(HEX(user), ':', HEX(siteURL))";
    private const ACCOUNT_AND_PASS = "CONCAT(HEX(user), ':', HEX(siteURL), ':', HEX(pass))";

    private function original($row, $withPass)
    {
        return strtoupper(bin2hex($row['user']) . ':' . bin2hex($row['siteURL']) . ($withPass ? ':' . bin2hex($row['pass']) : ''));
    }

    public function query($sql)
    {
        if (!preg_match('~^SELECT user, siteURL, pass, (' . preg_quote(self::ACCOUNT, '~') . '|' . preg_quote(self::ACCOUNT_AND_PASS, '~')
            . ') AS original FROM streamers WHERE id = ([0-9]+)$~D', $sql, $match)) {
            throw new RuntimeException('Expected a read of the account');
        }
        if ($this->failure === 'read') { return false; }
        $id = (int) $match[2];
        if ($this->beforeRead) { ($this->beforeRead)($id); }
        $row = ObjectYPT::$rows[$id] ?? null;
        if ($row) { $row['original'] = $this->original($row, $match[1] === self::ACCOUNT_AND_PASS); }
        if ($this->latin1Results && $row) {
            $row['user'] = preg_replace('/[^\x00-\xff]/u', '?', $row['user']);
        }
        return new class($row) {
            private $row;
            public function __construct($row) { $this->row = $row; }
            public function fetch_assoc() { return $this->row; }
        };
    }

    public function prepare($sql)
    {
        $update = 'UPDATE streamers SET pass = ?, modified = now() WHERE id = ? AND ';
        if ($sql !== $update . self::ACCOUNT . ' = ?' && $sql !== $update . self::ACCOUNT_AND_PASS . ' = ?') {
            throw new RuntimeException('Unexpected password update');
        }
        if ($this->failure === 'prepare') { return false; }
        return new class($this, $sql === $update . self::ACCOUNT_AND_PASS . ' = ?') {
            public $affected_rows = 0;
            private $db, $withPass, $pass, $id, $original;
            public function __construct($db, $withPass) { $this->db = $db; $this->withPass = $withPass; }
            public function bind_param($types, $pass, $id, $original) {
                $this->original = $original;
                $this->pass = $pass;
                $this->id = $id;
                return $types === 'sis' && $this->db->failure !== 'bind';
            }
            public function execute() {
                $this->affected_rows = $this->db->update($this->id, $this->pass, $this->original, $this->withPass);
                return $this->db->failure !== 'execute';
            }
        };
    }

    public function update($id, $pass, $original, $withPass)
    {
        // Another writer can finish between the read and the update.
        if ($this->afterRead) { ($this->afterRead)($id); }
        ++$this->updates;
        if ($this->failure === 'exception') { throw new mysqli_sql_exception('Update failed'); }
        if (in_array($this->failure, ['execute', 'no change'], true)) { return 0; }
        $row = ObjectYPT::$rows[$id] ?? null;
        if (!$row || $this->original($row, $withPass) !== $original || $row['pass'] === $pass) { return 0; }
        ObjectYPT::$rows[$id]['pass'] = $pass;
        return 1;
    }
}
