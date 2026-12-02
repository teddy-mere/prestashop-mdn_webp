<?php
class ConvertToWebp {
    const EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif'];

    public static function getQuality()
    {
        return (int) Configuration::get("MDN_WEBP_QUALITY", null, null, null, 80);
    }

    // source : https://www.php.net/manual/en/function.imagewebp.php#126837
    public static function webpImage($source, $quality = 100, $removeOld = false, $webp_folder = false)
    {
        if (!function_exists('imagewebp') || !is_file($source)) {
            return $source;
        }

        if (strtolower(pathinfo($source, PATHINFO_EXTENSION)) === 'gif' && self::isAnimatedGif($source)) {
            return $source;
        }

        // infos
        $dir = pathinfo($source, PATHINFO_DIRNAME);
        $name = pathinfo($source, PATHINFO_FILENAME);

        //dossier
        if($webp_folder) {
            mkdir($dir . DIRECTORY_SEPARATOR . ($webp_folder ? "webp" . DIRECTORY_SEPARATOR : ""), 0777);
        }

        // image
        $destination = $dir . DIRECTORY_SEPARATOR . ($webp_folder ? "webp" . DIRECTORY_SEPARATOR : "") . $name .  '.webp';
        $info = @getimagesize($source);
        if (!$info) {
            return $source;
        }
        $isAlpha = false;
        if ($info['mime'] == 'image/jpeg')
            $image = @imagecreatefromjpeg($source);
        elseif ($isAlpha = $info['mime'] == 'image/gif') {
            $image = @imagecreatefromgif($source);
        } elseif ($isAlpha = $info['mime'] == 'image/png') {
            $image = @imagecreatefrompng($source);
        } else {
            return $source;
        }
        if (!$image) {
            return $source;
        }
        if ($isAlpha) {
            imagepalettetotruecolor($image);
            imagealphablending($image, true);
            imagesavealpha($image, true);
        }
        imagewebp($image, $destination, $quality);
        imagedestroy($image);

        if ($removeOld)
            unlink($source);

        return $destination;
    }

    public static function convertIfNeeded($file)
    {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS, true) || !is_file($file)) {
            return null;
        }
        $webp = pathinfo($file, PATHINFO_DIRNAME) . DIRECTORY_SEPARATOR . pathinfo($file, PATHINFO_FILENAME) . '.webp';
        if (is_file($webp) && filemtime($webp) >= filemtime($file)) {
            return null;
        }
        $result = self::webpImage($file, self::getQuality(), false, false);
        return $result !== $file ? $result : null;
    }

    public static function isAnimatedGif($file)
    {
        $handle = @fopen($file, 'rb');
        if (!$handle) {
            return false;
        }
        $count = 0;
        while (!feof($handle) && $count < 2) {
            $chunk = fread($handle, 1024 * 100);
            $count += preg_match_all('#\x00\x21\xF9\x04.{4}\x00[\x2C\x21]#s', $chunk, $matches);
        }
        fclose($handle);
        return $count > 1;
    }

    public static function doForCategory($category)
    {
        $str = '{'.$category.','.$category.'-*}';
        $destinations = [];
        $folder = glob(_PS_IMG_DIR_ . "c" . DIRECTORY_SEPARATOR . "$str.{jpg,JPG,jpeg,JPEG,png,PNG}", GLOB_BRACE);
        foreach ($folder as $value) {
            $file = basename($value);
            $destination = self::webpImage(_PS_IMG_DIR_ . "c" . DIRECTORY_SEPARATOR . "$file", Configuration::get("MDN_WEBP_QUALITY", null, null, null, 80), false, false);
            $destinations[] = $destination;
        }
        return ($destinations);
    }

    public static function doForPath($path)
    {
        $destinations = [];
        $folder = glob($path, GLOB_BRACE);
        foreach ($folder as $value) {
            $file = basename($value);
            $directory = dirname($path);
            $destination = self::webpImage($directory . DIRECTORY_SEPARATOR . "$file", Configuration::get("MDN_WEBP_QUALITY", null, null, null, 80), false, false);
            $destinations[] = $destination;
        }
        return ($destinations);
    }

    public static function doForProductImage($path)
    {
        $destinations = [];
        $path_without_last = implode("/", array_slice(explode("/", $path), 0, -1));
        $folder = glob(_PS_IMG_DIR_ . "p" . DIRECTORY_SEPARATOR . $path . "*.{jpg,JPG,jpeg,JPEG,png,PNG}", GLOB_BRACE);
        foreach ($folder as $value) {
            $file = basename($value);
            $destination = self::webpImage(_PS_IMG_DIR_ . "p" . DIRECTORY_SEPARATOR . $path_without_last . DIRECTORY_SEPARATOR .   "$file", Configuration::get("MDN_WEBP_QUALITY", null, null, null, 80), false, false);
            $destinations[] = $destination;
        }
        return ($destinations);
    }

    public static function doForDirectory($dir)
    {
        $destinations = [];
        $root = realpath(_PS_ROOT_DIR_);
        $real = realpath($dir);
        if (!$real || !is_dir($real) || !self::isInside($real, $root)) {
            return $destinations;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $fileInfo) {
            if (!$fileInfo->isFile()) {
                continue;
            }
            $destination = self::convertIfNeeded($fileInfo->getPathname());
            if ($destination) {
                $destinations[] = $destination;
            }
        }
        return $destinations;
    }

    public static function getCustomDirectories()
    {
        $raw = (string) Configuration::get('MDN_WEBP_EXTRA_DIRS');
        $dirs = [];
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '..') !== false) {
                continue;
            }
            $dirs[] = rtrim(_PS_ROOT_DIR_, '/\\') . DIRECTORY_SEPARATOR . ltrim($line, '/\\');
        }
        return $dirs;
    }

    public static function doForCustomDirectories()
    {
        $destinations = [];
        foreach (self::getCustomDirectories() as $dir) {
            $destinations = array_merge($destinations, self::doForDirectory($dir));
        }
        return $destinations;
    }

    public static function getLogoFiles()
    {
        $keys = ['PS_LOGO', 'PS_LOGO_MAIL', 'PS_LOGO_INVOICE', 'PS_STORES_ICON'];
        $files = [];
        foreach (Shop::getShops(false, null, true) as $idShop) {
            foreach ($keys as $key) {
                $name = Configuration::get($key, null, null, (int) $idShop);
                if ($name) {
                    $files[] = _PS_IMG_DIR_ . basename($name);
                }
            }
        }
        return array_unique($files);
    }

    public static function doForLogos()
    {
        $destinations = [];
        foreach (self::getLogoFiles() as $file) {
            $destination = self::convertIfNeeded($file);
            if ($destination) {
                $destinations[] = $destination;
            }
        }
        return $destinations;
    }

    public static function localPathFromUrl($url)
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES));
        if ($url === '' || stripos($url, 'data:') === 0) {
            return null;
        }
        $parts = parse_url(preg_replace('/[?#].*$/', '', $url));
        if (!$parts || empty($parts['path'])) {
            return null;
        }

        if (!empty($parts['host'])) {
            $hosts = array_filter([Tools::getShopDomain(false), Tools::getShopDomainSsl(false)]);
            if (!in_array($parts['host'], $hosts, true)) {
                return null;
            }
        }

        $ext = strtolower(pathinfo($parts['path'], PATHINFO_EXTENSION));
        if (!in_array($ext, self::EXTENSIONS, true)) {
            return null;
        }

        $path = rawurldecode($parts['path']);
        $base = rtrim(__PS_BASE_URI__, '/');
        if ($base !== '' && strpos($path, $base . '/') === 0) {
            $path = substr($path, strlen($base));
        }

        $real = realpath(rtrim(_PS_ROOT_DIR_, '/\\') . $path);
        $root = realpath(_PS_ROOT_DIR_);
        if (!$real || !is_file($real) || !self::isInside($real, $root)) {
            return null;
        }
        return $real;
    }

    public static function extractLocalImages($html)
    {
        if (!is_string($html) || $html === '') {
            return [];
        }
        $urls = [];
        if (preg_match_all('/\b(?:src|data-src|data-lazy-src|srcset|data-srcset)\s*=\s*["\']([^"\']+)["\']/i', $html, $m)) {
            foreach ($m[1] as $value) {
                foreach (explode(',', $value) as $candidate) {
                    $candidate = preg_split('/\s+/', trim($candidate));
                    $urls[] = $candidate[0];
                }
            }
        }
        if (preg_match_all('/url\(\s*["\']?([^)"\']+)["\']?\s*\)/i', $html, $m)) {
            $urls = array_merge($urls, $m[1]);
        }

        $files = [];
        foreach (array_unique($urls) as $url) {
            $path = self::localPathFromUrl($url);
            if ($path) {
                $files[$path] = $path;
            }
        }
        return array_values($files);
    }

    public static function doForHtml($html)
    {
        $destinations = [];
        foreach (self::extractLocalImages($html) as $file) {
            $destination = self::convertIfNeeded($file);
            if ($destination) {
                $destinations[] = $destination;
            }
        }
        return $destinations;
    }

    public static function doForField($value)
    {
        $destinations = [];
        foreach ((array) $value as $html) {
            $destinations = array_merge($destinations, self::doForHtml($html));
        }
        return $destinations;
    }

    public static function doForAllDescriptions()
    {
        $sources = [
            'product_lang' => ['description', 'description_short'],
            'category_lang' => ['description', 'additional_description'],
            'cms_lang' => ['content'],
            'manufacturer_lang' => ['description', 'short_description'],
            'supplier_lang' => ['description'],
        ];

        $db = Db::getInstance();
        $destinations = [];
        $seen = [];

        foreach ($sources as $table => $columns) {
            $existing = array_column(
                (array) $db->executeS('SHOW COLUMNS FROM `' . _DB_PREFIX_ . bqSQL($table) . '`'),
                'Field'
            );
            $columns = array_values(array_intersect($columns, $existing));
            if (!$columns) {
                continue;
            }
            $sql = 'SELECT `' . implode('`, `', array_map('bqSQL', $columns)) . '` FROM `' . _DB_PREFIX_ . bqSQL($table) . '`';
            $result = $db->query($sql);
            while ($row = $db->nextRow($result)) {
                foreach ($row as $html) {
                    foreach (self::extractLocalImages($html) as $file) {
                        if (isset($seen[$file])) {
                            continue;
                        }
                        $seen[$file] = true;
                        $destination = self::convertIfNeeded($file);
                        if ($destination) {
                            $destinations[] = $destination;
                        }
                    }
                }
            }
        }
        return $destinations;
    }

    private static function isInside($path, $root)
    {
        return $root !== false && strpos($path, $root . DIRECTORY_SEPARATOR) === 0;
    }
}