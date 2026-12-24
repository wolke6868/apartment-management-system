<?php
/**
 * Reads an uploaded CSV file into memory: nothing is copied or stored. PHP removes the upload after
 * the request. See docs/UPLOAD_SECURITY.md.
 */
class CsvHelper {
    const MAX_BYTES = 1048576;  // 1 MiB
    const MAX_ROWS = 200;       // data rows; one password hash per account

    // Accepted header names (start of the cell, lower case), in column order.
    const NAME = '/^(name|fullname|họ và tên|họ tên|tên)/u';
    const PHONE = '/^(phone|số điện thoại|điện thoại|sđt|sdt)/u';
    const ID_CARD = '/^(idcard|id_card|cccd|cmnd|số giấy tờ)/u';
    const EMAIL = '/^(email|e-mail)/u';
    const DOB = '/^(dob|ngày sinh)/u';
    const GENDER = '/^(gender|giới tính)/u';

    /**
     * @param array $fields   form field names that may carry the file
     * @param array $columns  header patterns in order
     * @param int   $required number of leading columns the header must have
     * @return array data rows, each with count($columns) trimmed cells; null for a row with extra cells
     */
    public static function read(array $fields, array $columns, $required) {
        $file = null;
        foreach ($fields as $field) {
            $file = UploadHelper::received($field, self::MAX_BYTES);
            if ($file !== null) break;
        }
        if ($file === null) throw new UploadException('Chưa chọn file.');
        if (UploadHelper::extension($file['name']) !== 'csv') throw new UploadException('Chỉ chấp nhận file .csv.');

        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (strpos($mime, 'text/') !== 0 && $mime !== 'application/csv') throw new UploadException('File không phải là CSV.');
        $text = file_get_contents($file['tmp_name']);
        if ($text === false) throw new UploadException('Không đọc được file.');
        return self::parse($text, $columns, $required);
    }

    public static function parse($text, array $columns, $required) {
        if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) $text = substr($text, 3);
        if (!mb_check_encoding($text, 'UTF-8')) throw new UploadException('File phải dùng bảng mã UTF-8 (Excel: "CSV UTF-8").');
        if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/', $text)) throw new UploadException('File không phải là CSV.');

        $firstLine = strtok($text, "\r\n");
        if ($firstLine === false) throw new UploadException('File rỗng.');
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $text);
        rewind($stream);
        try {
            $header = fgetcsv($stream, null, $delimiter, '"', '');
            while ($header && trim((string)end($header)) === '') array_pop($header);
            if (!$header || count($header) < $required || count($header) > count($columns)) {
                throw new UploadException('Tiêu đề cột không đúng định dạng.');
            }
            foreach ($header as $i => $cell) {
                if (!preg_match($columns[$i], mb_strtolower(trim((string)$cell), 'UTF-8'))) {
                    throw new UploadException('Tiêu đề cột không đúng định dạng.');
                }
            }

            $rows = [];
            $width = count($columns);
            while (($row = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
                $row = array_map(function ($cell) { return trim((string)$cell); }, $row);
                if (implode('', $row) === '') continue;
                // The whole file is refused: a partial import of a truncated list would go unnoticed.
                if (count($rows) >= self::MAX_ROWS) throw new UploadException('File vượt quá ' . self::MAX_ROWS . ' dòng dữ liệu.');
                $rows[] = implode('', array_slice($row, $width)) === ''
                    ? array_pad(array_slice($row, 0, $width), $width, '') : null;
            }
            if (!$rows) throw new UploadException('File không có dòng dữ liệu nào.');
            return $rows;
        } finally {
            fclose($stream);
        }
    }

    /** A person's name: not empty, fits the column, no markup and not a spreadsheet formula. */
    public static function validName($name) {
        return $name !== '' && mb_strlen($name, 'UTF-8') <= 100 && !preg_match('/^[=+\-@]|[<>\x00-\x1f]/u', $name);
    }

    /** Digits of a phone cell, with the leading zero Excel drops put back; '' if it holds other text. */
    public static function phone($cell) {
        if (!preg_match('/^[0-9 .()+\-\']*$/', $cell)) return '';
        $digits = preg_replace('/[^0-9]/', '', $cell);
        return strlen($digits) === 9 ? '0' . $digits : $digits;
    }

    /** '' (unknown) or a real date as YYYY-mm-dd; null if neither. */
    public static function date($cell) {
        if ($cell === '') return '';
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $cell, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
        return $cell;
    }

    public static function gender($cell) {
        $known = ['' => 'Nam', 'nam' => 'Nam', 'nữ' => 'Nữ'];
        return $known[mb_strtolower($cell, 'UTF-8')] ?? null;
    }
}
