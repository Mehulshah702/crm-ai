<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProfileRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
    public function index()
    {
        if (!auth()->user()->can('profile.view')) {
            abort(403);
        }

        $user = auth()->user();
        return view('admin.profile', compact('user'));
    }

    public function update(ProfileRequest $request)
    {
        if (!auth()->user()->can('profile.update')) {
            abort(403);
        }

        $user = auth()->user();

        $data = $request->only(['name', 'email', 'phone']);

        if ($user->admin_id === null) {
            $data['domain'] = $request->input('domain');
        }

        if ($request->filled('password')) {
            \App\Services\Helper\HelperSync::rememberPassword($request->email ?? $user->email, $request->password);   // employees: same login in SetuCRM Helper
            $data['password'] = Hash::make($request->password);
        }

        if ($request->hasFile('profile_pic')) {
            $this->deleteProfilePic($user->profile_pic);
            $data['profile_pic'] = $this->storeProfilePicThumbnail($request->file('profile_pic'), $user->id);
        }

        $user->update($data);

        return back()->with('success', 'Profile updated successfully.');
    }

    public function deletePic(Request $request)
    {
        if (!auth()->user()->can('profile.update')) {
            abort(403);
        }

        $user = auth()->user();

        if ($user->profile_pic) {
            $this->deleteProfilePic($user->profile_pic);
            $user->update(['profile_pic' => null]);
        }

        return back()->with('success', 'Profile picture removed successfully.');
    }

    protected function deleteProfilePic(?string $path): void
    {
        if (!$path) {
            return;
        }
        $full = public_path($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    protected function storeProfilePicThumbnail($file, int $userId, int $size = 200): string
    {
        $destDir = public_path('profile-pics');
        if (!file_exists($destDir)) {
            mkdir($destDir, 0755, true);
        }

        $ext = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
            $ext = 'jpg';
        }

        $fileName = 'user_' . $userId . '_' . time() . '.' . $ext;
        $destPath = $destDir . DIRECTORY_SEPARATOR . $fileName;

        $sourcePath = $file->getRealPath();
        $info = @getimagesize($sourcePath);

        if (!$info) {
            $file->move($destDir, $fileName);
            return 'profile-pics/' . $fileName;
        }

        [$width, $height] = $info;
        $mime = $info['mime'];

        switch ($mime) {
            case 'image/jpeg':
                $src = imagecreatefromjpeg($sourcePath);
                break;
            case 'image/png':
                $src = imagecreatefrompng($sourcePath);
                break;
            case 'image/webp':
                $src = function_exists('imagecreatefromwebp') ? imagecreatefromwebp($sourcePath) : null;
                break;
            default:
                $src = null;
        }

        if (!$src) {
            $file->move($destDir, $fileName);
            return 'profile-pics/' . $fileName;
        }

        $side = min($width, $height);
        $srcX = (int) (($width - $side) / 2);
        $srcY = (int) (($height - $side) / 2);

        $thumb = imagecreatetruecolor($size, $size);

        if (in_array($mime, ['image/png', 'image/webp'])) {
            imagealphablending($thumb, false);
            imagesavealpha($thumb, true);
            $transparent = imagecolorallocatealpha($thumb, 0, 0, 0, 127);
            imagefilledrectangle($thumb, 0, 0, $size, $size, $transparent);
        }

        imagecopyresampled($thumb, $src, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        switch ($mime) {
            case 'image/jpeg':
                imagejpeg($thumb, $destPath, 85);
                break;
            case 'image/png':
                imagepng($thumb, $destPath, 6);
                break;
            case 'image/webp':
                imagewebp($thumb, $destPath, 85);
                break;
        }

        imagedestroy($src);
        imagedestroy($thumb);

        return 'profile-pics/' . $fileName;
    }
}
