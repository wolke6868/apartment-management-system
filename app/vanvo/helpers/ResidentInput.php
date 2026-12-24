<?php
/** Server-side rules of a resident profile, matching the columns of the residents table. */
class ResidentInput {
    const FIELDS = ['fullname', 'phone', 'id_card', 'email', 'dob', 'gender'];
    /** Who the person is. Phone and e-mail are contact details. */
    const IDENTITY_FIELDS = ['fullname', 'id_card', 'dob', 'gender'];

    /** Trimmed strings; an empty birth date becomes NULL. */
    public static function normalize(array $input) {
        $data = [];
        foreach (self::FIELDS as $field) $data[$field] = is_string($input[$field] ?? null) ? trim($input[$field]) : '';
        if ($data['dob'] === '') $data['dob'] = null;
        return $data;
    }

    /** Fields of $data that differ from the stored profile. An empty value for an unusable stored one is no change. */
    public static function changedFields(array $data, $stored) {
        return array_values(array_filter(self::FIELDS, function ($field) use ($data, $stored) {
            $old = (string)$stored->$field;
            if ($field === 'dob' && $data[$field] === null) return self::isDate($old);
            if ($field === 'gender' && $data[$field] === '') return false;
            return (string)$data[$field] !== $old;
        }));
    }

    /** The first problem among $fields, or null. */
    public static function error(array $data, array $fields = self::FIELDS) {
        foreach ($fields as $field) {
            $value = $data[$field];
            switch ($field) {
                case 'fullname':
                    if ($value === '' || mb_strlen($value, 'UTF-8') > 100 || preg_match('/[\x00-\x1F\x7F]/', $value)) {
                        return 'Họ tên bắt buộc, tối đa 100 ký tự.';
                    }
                    break;
                case 'phone':
                    if (!preg_match('/\A\d{9,11}\z/', $value)) return 'SĐT phải gồm 9 đến 11 chữ số.';
                    break;
                case 'id_card':
                    if (!preg_match('/\A[A-Za-z0-9]{6,20}\z/', $value)) return 'Số giấy tờ tùy thân bắt buộc, gồm 6 đến 20 chữ số hoặc chữ cái.';
                    break;
                case 'email':
                    if ($value !== '' && (mb_strlen($value, 'UTF-8') > 100 || !Email::isValid($value))) return 'Email không hợp lệ.';
                    break;
                case 'dob':
                    if ($value !== null && (!self::isDate($value) || $value > date('Y-m-d'))) {
                        return 'Ngày sinh không hợp lệ.';
                    }
                    break;
                case 'gender':
                    if ($value !== 'Nam' && $value !== 'Nữ') return 'Giới tính không hợp lệ.';
                    break;
            }
        }
        return null;
    }

    /** A real calendar date written YYYY-MM-DD, from 1900 on. */
    private static function isDate($value) {
        return preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', (string)$value, $m)
            && (int)$m[1] >= 1900 && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }
}
