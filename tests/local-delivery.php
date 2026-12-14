<?php
declare(strict_types=1);

use GambWPStaticGuard\Local_Delivery;

$transaction = __DIR__ . '/runtime/copy-' . bin2hex(random_bytes(6));
$archive = $transaction . '/archive';
$destination = $transaction . '/published';
$manifest = $destination . '/.gamb-static-files.json';
mkdir($archive . '/z-locked', 0777, true);
mkdir($destination, 0777, true);
file_put_contents($destination . '/index.html', 'última publicação aprovada');
file_put_contents($destination . '/z-locked', 'arquivo externo ao manifesto');
file_put_contents($destination . '/stale.html', 'arquivo da entrega anterior');
file_put_contents($manifest, '["index.html","stale.html"]');
file_put_contents($archive . '/index.html', 'tentativa nova');
file_put_contents($archive . '/z-locked/x.html', 'conflito de permissão ou caminho');
try {
    try {
        Local_Delivery::publish($archive, $destination, true);
        expect(false, 'A entrega deve reportar a falha de gravação.');
    } catch (RuntimeException $error) {
        expect(file_get_contents($destination . '/index.html') === 'última publicação aprovada', 'Restaurar a Home depois de falhar durante a gravação.');
        expect(file_get_contents($manifest) === '["index.html","stale.html"]', 'Manter o manifesto da publicação anterior.');
        expect(!get_option(Local_Delivery::JOURNAL), 'Limpar a transação após restaurar.');
    }
    unlink($archive . '/z-locked/x.html');
    Local_Delivery::publish($archive, $destination, true);
    expect(file_get_contents($destination . '/index.html') === 'tentativa nova', 'Publicar a tentativa corrigida.');
    expect(is_file($destination . '/z-locked') && !is_file($destination . '/stale.html'), 'Remover somente arquivos gerenciados obsoletos.');
    expect(json_decode(file_get_contents($manifest), true) === array('index.html'), 'Gravar o manifesto compatível com a entrega.');
} finally {
    $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($transaction, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($items as $item) {
        for ($retry = 0; $retry < 5; ++$retry) {
            $removed = $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            if ($removed) { break; }
            usleep(50000);
        }
    }
    @rmdir($transaction);
}
