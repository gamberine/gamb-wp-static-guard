"""Verify the connector ZIP produced by the synthetic PHP integration test."""
from pathlib import Path
from zipfile import ZipFile

root=Path(__file__).resolve().parent/'runtime/private-storage/packages'
packages=list(root.glob('gamb-static-theme-*.zip'))
assert packages,'The connector integration must generate a package.'
latest=max(packages,key=lambda path:path.stat().st_mtime_ns)
with ZipFile(latest) as archive:
    assert archive.testzip() is None
    names=archive.namelist()
    assert names and len(names)==len(set(names))
    assert any(name.endswith('.css') for name in names)
    assert all(not name.endswith(('.php','.sql','.log','.map')) for name in names)
    assert not any(name in ('.htaccess','_headers','web.config') for name in names)
print('Connector ZIP: CRC, unique entries, CSS, no server code, maps or server policy files verified.')
