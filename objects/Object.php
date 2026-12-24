<?php

interface ObjectInterface
{

    public static function getTableName();

    public static function getSearchFieldsNames();
}

abstract class ObjectYPT implements ObjectInterface
{

    private $fieldsName = [];
    protected $id;

    protected function load($id)
    {
        $user = self::getFromDb($id);
        if (empty($user)) {
            return false;
        }
        foreach ($user as $key => $value) {
            $this->$key = $value;
        }
        return true;
    }

    public function __construct($id)
    {
        if (!empty($id)) {
            // get data from id
            $this->load($id);
        }
    }

    protected static function getFromDb($id)
    {
        global $global;
        $id = intval($id);
        $sql = "SELECT SQL_NO_CACHE * FROM " . static::getTableName() . " WHERE id = $id LIMIT 1";
        $global['lastQuery'] = $sql;
        /**
         * @var array $global
         */
        $res = $global['mysqli']->query($sql);
        return $res ? $res->fetch_assoc() : false;
    }


    public static function getAll()
    {
        global $global;
        $sql = "SELECT * FROM  " . static::getTableName() . " WHERE 1=1 ";

        $sql .= self::getSqlFromPost();

        $global['lastQuery'] = $sql;
        /**
         * @var array $global
         */
        $res = $global['mysqli']->query($sql);
        $rows = [];
        if ($res) {
            while ($row = $res->fetch_assoc()) {
                $rows[] = $row;
            }
        } else {
            die($sql . '\nError : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
        }
        return $rows;
    }

    public static function getTotal()
    {
        //will receive
        //current=1&rowCount=10&sort[sender]=asc&searchPhrase=
        global $global;
        $sql = "SELECT id FROM  " . static::getTableName() . " WHERE 1=1  ";

        $sql .= self::getSqlSearchFromPost();

        $global['lastQuery'] = $sql;
        /**
         * @var array $global
         */
        $res = $global['mysqli']->query($sql);

        return $res->num_rows;
    }

    public static function getSqlFromPost()
    {

        global $global;
        $sql = self::getSqlSearchFromPost();

        if (!empty($_POST['sort'])) {
            $orderBy = [];
            foreach ($_POST['sort'] as $key => $value) {
                // Prevent SQL injection: allow only alphanumeric characters and underscores in column names
                $key = preg_replace('/[^a-zA-Z0-9_]/', '', $key);
                // Restrict sort direction to a strict whitelist
                $value = strtolower(trim($value));
                if (!in_array($value, ['asc', 'desc'])) {
                    $value = 'asc';
                }
                if (!empty($key)) {
                    $orderBy[] = " `{$key}` {$value} ";
                }
            }
            $sql .= " ORDER BY " . implode(",", $orderBy);
        } else {
            //$sql .= " ORDER BY CREATED DESC ";
        }

        if (!empty($_POST['rowCount']) && !empty($_POST['current']) && $_POST['rowCount'] > 0) {
            $_POST['rowCount'] = intval($_POST['rowCount']);
            $_POST['current'] = intval($_POST['current']);
            $current = ($_POST['current'] - 1) * $_POST['rowCount'];
            $sql .= " LIMIT $current, {$_POST['rowCount']} ";
        } else {
            $_POST['current'] = 1;
            $_POST['rowCount'] = 0;
            //$sql .= " LIMIT 12 ";
        }
        return $sql;
    }

    public static function getSqlSearchFromPost()
    {
        $sql = "";
        if (!empty($_POST['searchPhrase'])) {
            $_GET['q'] = $_POST['searchPhrase'];
        }
        if (!empty($_GET['q'])) {
            global $global;
            $search = $global['mysqli']->real_escape_string($_GET['q']);

            $like = [];
            $searchFields = static::getSearchFieldsNames();
            foreach ($searchFields as $value) {
                $like[] = " {$value} LIKE '%{$search}%' ";
            }
            if (!empty($like)) {
                $sql .= " AND (" . implode(" OR ", $like) . ")";
            } else {
                $sql .= " AND 1=1 ";
            }
        }

        return $sql;
    }

    public function save()
    {
        global $global;
        $fieldsName = $this->getAllFields();
        if (!empty($this->id)) {
            $sql = "UPDATE " . static::getTableName() . " SET ";
            $fields = [];
            foreach ($fieldsName as $value) {
                if (strtolower($value) == 'created') {
                    // do nothing
                } elseif (strtolower($value) == 'modified') {
                    $fields[] = " {$value} = now() ";
                } else {
                    $escapedValue = $global['mysqli']->real_escape_string($this->$value);
                    $fields[] = " `{$value}` = '{$escapedValue}' ";
                }
            }
            $sql .= implode(", ", $fields);
            $sql .= " WHERE id = {$this->id}";
        } else {
            $sql = "INSERT INTO " . static::getTableName() . " ( ";
            $sql .= "`" . implode("`,`", $fieldsName) . "` )";
            $fields = [];
            foreach ($fieldsName as $value) {
                if (strtolower($value) == 'id' && empty($this->$value)) {
                    $fields[] = " NULL ";
                } else if (strtolower($value) == 'created' || strtolower($value) == 'modified') {
                    $fields[] = " now() ";
                } elseif (!isset($this->$value)) {
                    $fields[] = " NULL ";
                } else {
                    if (preg_match('/_id$/', $value)) {
                        $id = intval($this->$value);
                        if (empty($id)) {
                            $fields[] = " NULL ";
                        } else {
                            $fields[] = " {$id} ";
                        }
                    } else {
                        $escapedValue = $global['mysqli']->real_escape_string($this->$value);
                        $fields[] = " '{$escapedValue}' ";
                    }
                }
            }
            $sql .= " VALUES (" . implode(", ", $fields) . ")";
        }
        //echo $sql;
        $global['lastQuery'] = $sql;
        /**
         * @var array $global
         */

        //error_log($sql);
        try {
            // PHP 8.1+ mysqli defaults to throwing mysqli_sql_exception instead of returning false,
            // so SQL errors (e.g. "Data too long for column") must be caught here or they fatal the whole request.
            $insert_row = $global['mysqli']->query($sql);
        } catch (\mysqli_sql_exception $e) {
            error_log($this->redactCredentialsInSQL($sql) . ' Error : (' . $e->getCode() . ') ' . $e->getMessage());
            return false;
        }

        if ($insert_row) {
            if (empty($this->id)) {
                $id = $global['mysqli']->insert_id;
            } else {
                $id = $this->id;
            }
            return $id;
        } else {
            error_log($this->redactCredentialsInSQL($sql) . ' Error : (' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
            return false;
        }
    }

    // The streamers table keeps the encoded password (pass) and the OAuth tokens (json). The queue table keeps
    // import addresses and the video hash.
    private function redactCredentialsInSQL($sql)
    {
        global $global;
        foreach (['pass', 'json'] as $field) {
            if (isset($this->$field) && is_string($this->$field) && $this->$field !== '') {
                $sql = str_replace("'" . $global['mysqli']->real_escape_string($this->$field) . "'", "'***'", $sql);
            }
        }
        return redactPasswordsForLog($sql);
    }

    private function getAllFields()
    {
        global $global, $mysqlHost, $mysqlUser, $mysqlPass, $mysqlDatabase;
        $sql = "SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = '{$mysqlDatabase}' AND TABLE_NAME = '" . static::getTableName() . "'";
        $global['lastQuery'] = $sql;

        $attempts = 0;
        $retryLimit = 1; // Maximum number of retry attempts

        while ($attempts <= $retryLimit) {
            try {
                $res = $global['mysqli']->query($sql);

                if ($res) {
                    $rows = [];
                    while ($row = $res->fetch_assoc()) {
                        $rows[] = $row["COLUMN_NAME"];
                    }
                    return $rows;
                } else {
                    throw new mysqli_sql_exception('(' . $global['mysqli']->errno . ') ' . $global['mysqli']->error);
                }
            } catch (mysqli_sql_exception $e) {
                if ($attempts < $retryLimit) {
                    $attempts++;
                    sleep(5); // Delay for 5 seconds before retrying
                    $global['mysqli'] = _mysql_new_connection($mysqlHost, $mysqlUser, $mysqlPass, $mysqlDatabase);
                } else {
                    die($e->getMessage());
                }
            }
        }
    }

    public function delete()
    {
        global $global;
        if (!empty($this->id)) {
            $sql = "DELETE FROM " . static::getTableName() . " ";
            $sql .= " WHERE id = {$this->id}";
            $global['lastQuery'] = $sql;
            //error_log("Delete Query: ".$sql);
            /**
             * @var array $global
             */
            return $global['mysqli']->query($sql);
        }
        error_log("Id for table " . static::getTableName() . " not defined for deletion");
        return false;
    }
}
