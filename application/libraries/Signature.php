<?php

defined('BASEPATH') OR exit('No direct script access allowed');

class Signature {

	const DIR          = 'signatures/';
	const PATH_PATTERN = '#^signatures/[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\.png$#';
	const IMAGE_TYPES  = array(IMAGETYPE_PNG => 'image/png', IMAGETYPE_JPEG => 'image/jpeg');
	const MAX_W = 600;
	const MAX_H = 220;
	const PAD   = 6;

	protected $config;

	public function __construct()
	{
		$CI =& get_instance();
		$CI->config->load('signature', TRUE);
		$this->config = $CI->config->item('signature');
	}

	public function dir()
	{
		$dir = PF_UPLOAD_DIR.self::DIR;
		if ( ! is_dir($dir)){
			mkdir($dir, 0775, TRUE);
			file_put_contents($dir.'index.html', '<!DOCTYPE html><title>403</title>');
		}
		return $dir;
	}

	/**
	 * @param array $file entri $_FILES
	 * @return string
	 */
	public function save_upload($file)
	{
		$error = $this->_upload_error($file) ?: $this->_image_file_error($file['tmp_name']);
		if ($error){
			$this->_reject($error);
		}
		$src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
		return $src ? $this->_save($src, 'Tanda tangan tidak terdeteksi. Gunakan tinta gelap di atas latar putih.') : $this->_reject('Gambar tidak dapat dibaca.');
	}

	/**
	 * @param string $data_uri
	 * @return string
	 */
	public function save_canvas($data_uri)
	{
		if ( ! is_string($data_uri) || ! preg_match('#^data:image/png;base64,([A-Za-z0-9+/=]+)$#', $data_uri, $m)){
			$this->_reject('Tanda tangan belum digambar.');
		}
		$png = base64_decode($m[1], TRUE);
		if ( ! $this->_is_valid_png($png)){
			$this->_reject('Gambar tanda tangan tidak valid.');
		}
		$src = @imagecreatefromstring($png);
		return $src ? $this->_save($src, 'Tanda tangan terlalu kecil — gambar ulang dengan goresan yang jelas.') : $this->_reject('Gambar tanda tangan tidak dapat dibaca.');
	}

	/** @return string */
	public function store($img)
	{
		$path = self::DIR.self::uuid().'.png';
		imagepng($img, $this->dir().basename($path), 9);
		return $path;
	}

	public function delete($path)
	{
		$file = $this->path($path);
		if ($file){
			@unlink($file);
		}
	}

	public function path($path)
	{
		$file = is_string($path) && preg_match(self::PATH_PATTERN, $path) ? PF_UPLOAD_DIR.$path : NULL;
		return $file && is_file($file) ? $file : NULL;
	}

	public function url($path)
	{
		if ( ! $this->path($path)){
			return NULL;
		}
		$base = $this->config['base_url'] !== '' ? $this->config['base_url'] : base_url();
		return rtrim($base, '/').'/'.$this->config['route'].'/'.basename($path);
	}

	public function data_uri($path)
	{
		$file = $this->path($path);
		return $file ? 'data:image/png;base64,'.base64_encode(file_get_contents($file)) : NULL;
	}

	public static function uuid()
	{
		$bytes    = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}

	/** @return string|NULL */
	protected function _upload_error($file)
	{
		if ( ! is_array($file) || ! isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) return 'Pilih file gambar tanda tangan.';
		if (in_array($file['error'], array(UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE), TRUE) || $file['size'] > $this->config['max_bytes']) return $this->_size_message();
		if ($file['error'] !== UPLOAD_ERR_OK || ! is_uploaded_file($file['tmp_name'])) return 'Unggahan gagal, coba lagi.';
		$ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
		return in_array($ext, $this->config['types'], TRUE) ? NULL : 'File harus berupa gambar '.strtoupper(implode(', ', $this->config['types'])).'.';
	}

	protected function _size_message()
	{
		return 'Ukuran file maksimal '.round($this->config['max_bytes'] / 1048576, 1).' MB.';
	}

	protected function _image_file_error($path)
	{
		$info = @getimagesize($path);
		$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
		if ( ! $info || ! isset(self::IMAGE_TYPES[$info[2]]) || self::IMAGE_TYPES[$info[2]] !== $mime) return 'File harus berupa gambar PNG atau JPG.';
		if ($info[0] < 60 || $info[1] < 20 || $info[0] > 5000 || $info[1] > 5000) return 'Ukuran gambar tidak sesuai (minimal 60×20 piksel, maksimal 5000×5000).';
		return NULL;
	}

	protected function _is_valid_png($png)
	{
		if ($png === FALSE || strlen($png) > $this->config['max_bytes'] || substr($png, 0, 8) !== "\x89PNG\r\n\x1a\n"){
			return FALSE;
		}
		$info = @getimagesizefromstring($png);
		return $info && $info[2] === IMAGETYPE_PNG && $info[0] <= 3000 && $info[1] <= 3000;
	}

	protected function _save($src, $empty_message)
	{
		$img = $this->_normalize($src);
		imagedestroy($src);
		if ( ! $img){
			$this->_reject($empty_message);
		}
		$path = $this->store($img);
		imagedestroy($img);
		return $path;
	}

	protected function _normalize($src)
	{
		$work = $this->_working_copy($src);
		$box  = $this->_erase_background($work);
		$out  = $box ? $this->_crop($work, $box) : NULL;
		imagedestroy($work);
		return $out;
	}

	protected function _working_copy($src)
	{
		$w     = imagesx($src);
		$h     = imagesy($src);
		$scale = min(1, 1200 / $w, 600 / $h);
		$work  = $this->_transparent_canvas(max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
		imagealphablending($work, TRUE);
		imagecopyresampled($work, $src, 0, 0, 0, 0, imagesx($work), imagesy($work), $w, $h);
		imagealphablending($work, FALSE);
		return $work;
	}

	protected function _transparent_canvas($w, $h)
	{
		$img = imagecreatetruecolor($w, $h);
		imagealphablending($img, FALSE);
		imagesavealpha($img, TRUE);
		imagefill($img, 0, 0, imagecolorallocatealpha($img, 255, 255, 255, 127));
		return $img;
	}

	/**
	 * @return array|NULL
	 */
	protected function _erase_background($img)
	{
		$box = array(imagesx($img), imagesy($img), -1, -1);
		for ($y = 0, $h = imagesy($img); $y < $h; $y++){
			$box = $this->_erase_row($img, $y, $box);
		}
		return $box[2] >= 0 && $box[2] - $box[0] >= 10 && $box[3] - $box[1] >= 5 ? $box : NULL;
	}

	protected function _erase_row($img, $y, array $box)
	{
		$clear = imagecolorallocatealpha($img, 255, 255, 255, 127);
		for ($x = 0, $w = imagesx($img); $x < $w; $x++){
			if ( ! $this->_is_ink(imagecolorat($img, $x, $y))){
				imagesetpixel($img, $x, $y, $clear);
				continue;
			}
			$box = array(min($box[0], $x), min($box[1], $y), max($box[2], $x), max($box[3], $y));
		}
		return $box;
	}

	protected function _is_ink($color)
	{
		$alpha = ($color >> 24) & 0x7F;
		$luma  = 0.299 * (($color >> 16) & 0xFF) + 0.587 * (($color >> 8) & 0xFF) + 0.114 * ($color & 0xFF);
		return $alpha <= 100 && $luma <= 200;
	}

	protected function _crop($work, array $box)
	{
		$x   = max(0, $box[0] - self::PAD);
		$y   = max(0, $box[1] - self::PAD);
		$tw  = min(imagesx($work), $box[2] + self::PAD + 1) - $x;
		$th  = min(imagesy($work), $box[3] + self::PAD + 1) - $y;
		$fit = min(1, self::MAX_W / $tw, self::MAX_H / $th);
		$out = $this->_transparent_canvas(max(1, (int) round($tw * $fit)), max(1, (int) round($th * $fit)));
		imagecopyresampled($out, $work, 0, 0, $x, $y, imagesx($out), imagesy($out), $tw, $th);
		return $out;
	}

	protected function _reject($message)
	{
		throw new Domain_exception($message);
	}
}
