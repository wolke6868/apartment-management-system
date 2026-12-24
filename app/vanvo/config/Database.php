<?php
class Database {
    private $host = DB_HOST;
    private $user = DB_USER;
    private $pass = DB_PASS;
    private $dbname = DB_NAME;

    // One connection per request, so a transaction covers every model. Not persistent: a request that
    // dies inside a transaction must not hand the open transaction to the next one.
    private static $shared = null;

    private $dbh;
    private $stmt;
    private $error;

    public function __construct() {
        if (self::$shared !== null) {
            $this->dbh = self::$shared;
            return;
        }
        $dsn = 'mysql:host=' . $this->host . ';dbname=' . $this->dbname;
        $options = array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
        );

        try {
            $this->dbh = self::$shared = new PDO($dsn, $this->user, $this->pass, $options);
        } catch(PDOException $e) {
            $this->error = $e->getMessage();
            // Do not show connection details (user, host) to the visitor.
            error_log('Database connection failed: ' . $this->error);
            http_response_code(500);
            exit('Không thể kết nối cơ sở dữ liệu. Vui lòng kiểm tra cấu hình.');
        }
    }

    /** Runs $work in one transaction (joins the current one); any exception rolls everything back. */
    public static function transaction(callable $work) {
        if (self::$shared === null) new self();
        if (self::$shared->inTransaction()) return $work();
        self::$shared->beginTransaction();
        try {
            $result = $work();
            self::$shared->commit();
            return $result;
        } catch (Throwable $e) {
            if (self::$shared->inTransaction()) self::$shared->rollBack();
            throw $e;
        }
    }

    /** A UNIQUE index refused the row (e.g. a concurrent request created the same e-mail first). */
    public static function isDuplicate(PDOException $e) {
        return ($e->errorInfo[1] ?? null) === 1062;
    }

    public function query($sql) {
        $this->stmt = $this->dbh->prepare($sql);
    }

    public function bind($param, $value, $type = null) {
        if(is_null($type)) {
            switch(true) {
                case is_int($value): $type = PDO::PARAM_INT; break;
                case is_bool($value): $type = PDO::PARAM_BOOL; break;
                case is_null($value): $type = PDO::PARAM_NULL; break;
                default: $type = PDO::PARAM_STR;
            }
        }
        $this->stmt->bindValue($param, $value, $type);
    }

    public function execute() {
        return $this->stmt->execute();
    }

    public function resultSet() {
        $this->execute();
        return $this->stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function single() {
        $this->execute();
        return $this->stmt->fetch(PDO::FETCH_OBJ);
    }

    public function rowCount() {
        return $this->stmt->rowCount();
    }
    
    // Hàm lấy ID vừa insert (Quan trọng cho logic tạo tòa nhà)
    public function lastInsertId() {
        return $this->dbh->lastInsertId();
    }
    // 1. Bắt đầu giao dịch
    public function beginTransaction() {
        return $this->dbh->beginTransaction();
    }

    // 2. Xác nhận (Lưu) giao dịch
    public function commit() {
        return $this->dbh->commit();
    }

    // 3. Hoàn tác (Hủy) giao dịch nếu lỗi
    public function rollBack() {
        return $this->dbh->rollBack();
    }
}
?>