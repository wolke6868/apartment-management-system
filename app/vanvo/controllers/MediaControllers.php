<?php
/**
 * The only way a stored image leaves the server. The caller names an object, never a file; the file name
 * comes from the database. See docs/UPLOAD_SECURITY.md.
 */
class MediaControllers extends Controller {
    public function __construct() {
        Auth::requireLogin();
        if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
            http_response_code(405);
            header('Allow: GET, HEAD');
            exit;
        }
        $this->mediaModel = $this->model('Media');
    }

    /** Own avatar; an admin may see any account's. */
    public function avatar($user_id) {
        $me = Auth::requireLogin();
        $id = Auth::id($user_id);
        if ($id === null) Auth::deny(404);
        Auth::allow((int)$me->id === $id || Auth::isAdmin()); // before the lookup: no account enumeration

        $user = $this->model('User')->getUserById($id);
        if (!$user) Auth::deny(404);
        $this->send('avatars', $user->avatar);
    }

    /** Admin: any building. Manager: assigned buildings. Resident: buildings of the own profile. */
    public function building($building_id) {
        $me = Auth::requireLogin();
        if ($me->role === Auth::RESIDENT) {
            $id = Auth::id($building_id);
            if ($id === null) Auth::deny(404);
            Auth::allow($this->mediaModel->isResidentOfBuilding($me->id, $id));
        } else {
            $id = (int)Auth::requireBuilding($building_id)->id;
        }
        $building = $this->mediaModel->getBuildingImage($id);
        if (!$building) Auth::deny(404);
        $this->send('buildings', $building->image);
    }

    private function send($kind, $name) {
        try {
            $path = MediaStorage::path($kind, $name);
        } catch (RuntimeException $e) {
            error_log('Media storage unavailable: ' . $e->getMessage());
            $path = null;
        }
        if ($path === null) Auth::deny(404); // no file, or a name from the old upload code

        $type = MediaStorage::TYPES[pathinfo($path, PATHINFO_EXTENSION)];
        if ((new finfo(FILEINFO_MIME_TYPE))->file($path) !== $type) Auth::deny(404);

        session_write_close(); // other requests of this session must not wait for the transfer
        header('Content-Type: ' . $type);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'");
        header('Cache-Control: private, no-store');
        header_remove('Pragma');
        header_remove('Expires');
        readfile($path);
        exit;
    }
}
