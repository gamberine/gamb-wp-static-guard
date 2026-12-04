<?php
use GambWPStaticGuard\Static_Import as Import;
use GambWPStaticGuard\Publication_View as View;

if (class_exists('ZipArchive')) {
    if (!function_exists('current_time')) { function current_time($type) { return gmdate('Y-m-d H:i:s'); } }
    (static function () use ($options) {
        $root = wp_normalize_path(sys_get_temp_dir()) . '/gamb-import-' . bin2hex(random_bytes(7));
        mkdir($root); mkdir($root . '/destination');
        $zipPath = $root . '/bundle.zip';
        $dest = $root . '/destination';
        $base = 'https://example.test/site/';
        $html = '<!doctype html><html><head><title>Portal</title><link rel="stylesheet" href="style.css"></head><body><main>Portal de teste</main></body></html>';
        $files = array('index.html'=>$html, 'style.css'=>'main{color:black}', View::RECEIPT=>json_encode(array('public_url'=>$base,'environment'=>'production')), '.htaccess'=>'Not copied');
        $zip = static function (array $entries) use ($zipPath): void {
            $archive = new ZipArchive();
            if (true !== $archive->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE)) { throw new RuntimeException('fixture ZIP'); }
            foreach ($entries as $name => $content) { $archive->addFromString($name, $content); }
            $archive->close();
        };
        $reject = static function (callable $test, string $label): void {
            try { $test(); } catch (DomainException $error) { expect(true,$label); return; }
            expect(false,$label);
        };
        $defaults = $options->get_all();
        try {
            $zip($files);
            $review = Import::review($zipPath,$base,'production');
            expect(array_keys($review) === array('index.html','style.css'), 'Só HTML/CSS saem da revisão.');
            expect(scandir($dest) === array('.','..'), 'Não tocar no destino durante revisão.');
            $reject(static function() use ($zipPath,$base) { Import::review($zipPath,$base,'preview'); }, 'Recusar ambiente divergente.');
            foreach (array('script.js'=> '/* fixture */','photo.png'=>'fixture','WP-ADMIN/template.html'=>$html,'nested/.hidden.css'=>'body{}','style.CSS'=>'body{}') as $name => $content) {
                $zip($files + array($name=>$content));
                $reject(static function() use ($zipPath,$base) { Import::review($zipPath,$base,'production'); }, 'Recusar entrada incompatível: ' . $name);
            }
            $zip(array_replace($files,array('index.html'=>str_replace('style.css','missing.css',$html))));
            $reject(static function() use ($zipPath,$base) { Import::review($zipPath,$base,'production'); }, 'Recusar CSS obrigatório ausente.');
            $zip(array_replace($files,array('index.html'=>'<!doctype html><html><head><title>Portal</title></head><body></body></html>')));
            $reject(static function() use ($zipPath,$base) { Import::review($zipPath,$base,'production'); }, 'Recusar home sem conteúdo.');
            file_put_contents($dest.'/style.css','cor anterior');
            $reject(static function() use ($dest,$base,$review) { Import::publish($dest,$base,'production',$review); }, 'Recusar arquivo diferente no destino.');
            expect(!file_exists($dest.'/index.html') && file_get_contents($dest.'/style.css')==='cor anterior', 'Falha preserva arquivo anterior e desfaz arquivo novo.');
            unlink($dest.'/style.css');
            Import::publish($dest,$base,'production',$review);
            expect(Import::paths($dest,$base,'production') === array('index.html','style.css'), 'Registro privado ativa a entrega.');
            expect(scandir($dest) === array('.','..','index.html','style.css'), 'Destino não recebe regras, manifesto JSON ou metadados.');
            expect(Import::paths($dest,$base,'preview') === null, 'Registro não ativa outro ambiente.');
            foreach (array('public_site_mode'=>'static','delivery_method'=>'local','local_dir'=>$dest,'destination_host'=>'example.test','destination_scheme'=>'https://','relative_path'=>'site','destination_url_type'=>'relative','destination_environment'=>'production') as $key=>$value) { $options->set($key,$value); }
            expect(View::status()['ready'], 'Modo estático reconhece a entrega importada.');
            expect(View::file_list($dest,$options->get_all(),$imported) === array('index.html','style.css') && $imported, 'Lista pública vem do registro privado.');
            file_put_contents($dest.'/.gamb-static-files.json',json_encode(array('index.html')));
            file_put_contents($dest.'/'.View::RECEIPT,$files[View::RECEIPT]);
            expect(View::file_list($dest,$options->get_all(),$imported) === array('index.html') && !$imported, 'Entrega nativa válida tem precedência.');
        } finally {
            foreach ($defaults as $key=>$value) { $options->set($key,$value); }
            foreach (array('index.html','style.css','.gamb-static-files.json',View::RECEIPT) as $name) { if (is_file($dest.'/'.$name)) { unlink($dest.'/'.$name); } }
            if (is_file($zipPath)) { unlink($zipPath); }
            rmdir($dest); rmdir($root);
            unset($GLOBALS['fixture_options'][Import::OPTION]);
        }
    })();
}
