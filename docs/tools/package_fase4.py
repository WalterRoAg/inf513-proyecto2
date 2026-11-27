from collections.abc import Iterator
from pathlib import Path
import gzip, hashlib, re, tarfile, tempfile

root = Path(__file__).resolve().parents[2]
artifact = root / '2026-2_INF513-P2_grupo09sa.tar.gz'
part = root / (artifact.name + '.part')
accepted = [
    'README.md', 'AGENTS.md', 'CODEX.md', '.gitignore', '.sdd', '.agents', 'docs', 'database',
    'backend/app', 'backend/bootstrap', 'backend/config', 'backend/database', 'backend/lang', 'backend/public',
    'backend/routes', 'backend/storage', 'backend/tests', 'backend/.env.example', 'backend/.gitignore',
    'backend/artisan', 'backend/composer.json', 'backend/composer.lock', 'backend/phpunit.xml',
    'frontend/src', 'frontend/tests', 'frontend/deploy', 'frontend/dist', 'frontend/.env.example', 'frontend/.gitignore',
    'frontend/index.html', 'frontend/package.json', 'frontend/package-lock.json', 'frontend/playwright.config.ts',
    'frontend/tsconfig.json', 'frontend/vite.config.ts'
]
sensitive = re.compile(rb'(?:sk|rk)_(?:test|live)_[A-Za-z0-9]{15,}|BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY')
blocked = {'node_modules', 'vendor', '.git', 'test-results', 'playwright-report', '.phpunit.cache', '__pycache__'}


def digest(path: Path) -> bytes:
    with path.open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').digest()


def files() -> Iterator[Path]:
    for item in accepted:
        path = root / item
        if not path.exists():
            raise FileNotFoundError(path)
        for entry in path.rglob('*') if path.is_dir() else [path]:
            if entry.is_symlink() or not entry.is_file():
                continue
            relative = entry.relative_to(root)
            if relative.parts[:2] == ('backend', 'storage') and entry.name != '.gitignore':
                continue
            if relative.parts[:2] == ('backend', 'bootstrap') and relative.parts[2:3] == ('cache',) and entry.name != '.gitignore':
                continue
            if any(x in blocked for x in relative.parts) or (entry.name.startswith('.env') and entry.name != '.env.example'):
                continue
            if sensitive.search(entry.read_bytes()):
                raise ValueError(f'Posible secreto en {relative}')
            yield relative


inventory = sorted(set(files()))
with part.open('wb') as compressed:
    with gzip.GzipFile(filename='', fileobj=compressed, mode='wb', mtime=0) as raw:
        with tarfile.open(fileobj=raw, mode='w') as archive:
            for path in inventory:
                item = archive.gettarinfo(str(root / path), arcname=path.as_posix())
                assert item.isfile(), path
                item.uid = item.gid = item.mtime = 0
                item.uname = item.gname = ''
                with (root / path).open('rb') as contents:
                    archive.addfile(item, contents)
with tempfile.TemporaryDirectory(prefix='auxiliares-verificacion-') as extracted:
    with tarfile.open(part, mode='r:gz') as archive:
        assert archive.getnames() == [item.as_posix() for item in inventory]
        archive.extractall(extracted, filter='data')
    for path in inventory:
        assert digest(root / path) == digest(Path(extracted) / path), path
part.replace(artifact)
print(f'{artifact.name}: {len(inventory)} archivos verificados por extracción y SHA-256 individual')
print('SHA-256 del paquete: ' + digest(artifact).hex())
