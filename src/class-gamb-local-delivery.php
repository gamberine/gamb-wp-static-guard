<?php
declare(strict_types=1);
namespace GambWPStaticGuard;
if (!defined('ABSPATH')) { exit; }

/** Journal only managed files; restore their previous bytes on interruption. */
final class Local_Delivery {
    private static function safe(string $root,string $relative,bool $create=false): string {
        if ($relative==='' || preg_match('~^/|^[A-Za-z]:|[\\\\\x00-\x1f]|(?:^|/)\.{1,2}(?:/|$)~',$relative)) { throw new \RuntimeException('Caminho de entrega inválido.'); }
        $parts=explode('/',$relative);array_pop($parts);$dir=$root;
        foreach($parts as $part) {
            $dir.='/'.$part;
            if (is_link($dir) || (file_exists($dir) && !is_dir($dir))) { throw new \RuntimeException('Pasta de entrega insegura.'); }
            if ($create && !is_dir($dir) && !mkdir($dir,0755)) { throw new \RuntimeException('Falha ao preparar a pasta de entrega.'); }
        }
        $path=$root.'/'.$relative;
        if (is_link($path) || (file_exists($path) && !is_file($path))) { throw new \RuntimeException('Arquivo de entrega inseguro.'); }
        return $path;
    }

    public static function publish(string $archive,string $destination,bool $clear,?callable $progress=null): array {
        $archive=rtrim(wp_normalize_path((string)realpath($archive)),'/');
        $destination=rtrim(wp_normalize_path((string)realpath($destination)),'/');
        if ($archive==='' || $destination==='' || $archive===$destination || str_starts_with($archive.'/',$destination.'/') || str_starts_with($destination.'/',$archive.'/')) { throw new \RuntimeException('Pastas de entrega sobrepostas.'); }
        $manifest='.gamb-static-files.json';$manifestPath=self::safe($destination,$manifest);
        $previous=is_file($manifestPath)?json_decode((string)file_get_contents($manifestPath),true):array();
        if (!is_array($previous) || array_values($previous)!==$previous || count($previous)>20000) { throw new \RuntimeException('Manifesto anterior inválido.'); }
        foreach($previous as$relative){if(!is_string($relative)||strlen($relative)>2048)throw new \RuntimeException('Entrada inválida no manifesto anterior.');self::safe($destination,$relative);}
        $current=array();
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($archive,\FilesystemIterator::SKIP_DOTS)) as $file) {
            $relative=str_replace('\\','/',substr($file->getPathname(),strlen($archive)+1));
            if ($file->isLink() || !$file->isFile() || !Output_Inventory::permitted($relative)) { throw new \RuntimeException('Arquivo não autorizado na entrega.'); }
            if ($relative!==$manifest) { $current[]=$relative; }
        }
        $current[]=$manifest;$current=array_values(array_unique($current));
        $next=$clear?$current:array_values(array_unique(array_merge($previous,$current)));
        // Server policy is owned by the host, even when an older plugin manifest listed it.
        $protected=array('.htaccess','_headers','web.config');
        $next=array_values(array_diff($next,$protected));
        $remove=$clear?array_values(array_diff($previous,$current,$protected)):array();
        $touched=array_values(array_unique(array_merge($current,$remove)));
        foreach($touched as $relative) {
            if (!is_string($relative)) { throw new \RuntimeException('Entrada inválida no manifesto.'); }
            $path=self::safe($destination,$relative);
            if (in_array($relative,$current,true) && $relative!==$manifest && is_file($path) && !in_array($relative,$previous,true) && hash_file('sha256',$path)!==hash_file('sha256',self::safe($archive,$relative))) { throw new \RuntimeException('Um arquivo não gerenciado ocupa o destino.'); }
        }
        $backup=Storage::directory('backups').'/delivery-'.bin2hex(random_bytes(12));
        if (!mkdir($backup,0700)) { throw new \RuntimeException('Falha ao preparar recuperação da entrega.'); }
        $journal=array();$changed=array();$committed=false;
        $rollback=static function()use(&$committed,&$journal,$destination,$backup):void {
            if($committed)return;
            foreach(array_reverse($journal,true)as$relative=>$existed) {
                $target=self::safe($destination,$relative,true);
                if($existed){if(!copy($backup.'/'.hash('sha256',$relative),$target))throw new \RuntimeException('Restauração incompleta; preserve o diário privado da entrega.');}
                elseif(is_file($target)&&!unlink($target)){throw new \RuntimeException('Falha ao restaurar o destino.');}
            }
        };
        register_shutdown_function($rollback);
        try {
            foreach($touched as$relative){$path=self::safe($destination,$relative);$exists=is_file($path);if($exists&&!copy($path,$backup.'/'.hash('sha256',$relative)))throw new \RuntimeException('Falha ao preservar a entrega anterior.');$journal[$relative]=$exists;}
            foreach($current as$index=>$relative) {
                if($progress)$progress($index,count($current));
                $path=self::safe($destination,$relative,true);
                $before=is_file($path)?hash_file('sha256',$path):false;
                if($relative===$manifest){if(file_put_contents($path,wp_json_encode($next))===false)throw new \RuntimeException('Falha ao gravar o manifesto.');}
                elseif(!copy(self::safe($archive,$relative),$path)){throw new \RuntimeException('Falha ao copiar a entrega.');}
                if($before!==hash_file('sha256',$path))$changed[]=$relative;
            }
            foreach($remove as$relative){$path=self::safe($destination,$relative);if(is_file($path)&&!unlink($path))throw new \RuntimeException('Falha ao remover arquivo obsoleto.');}
            $committed=true;
        } catch(\Throwable $error) {
            $rollback();$committed=true;throw $error;
        } finally {
            if($committed){foreach(glob($backup.'/*')?:array()as$file){unlink($file);}@rmdir($backup);}
        }
        return $changed;
    }
}
