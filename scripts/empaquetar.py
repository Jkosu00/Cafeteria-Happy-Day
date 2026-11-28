"""Genera las distribuciones desde listas explícitas para excluir los datos locales."""
from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import argparse

PROJECT = Path(__file__).resolve().parents[1]
SOURCE_DIRS = ("app", "bootstrap", "config", "database", "lang", "resources", "routes", "scripts", "tests", ".github", "docs/entrega")
SOURCE_FILES = (".env.example", ".gitignore", ".dockerignore", ".gitattributes", ".editorconfig", ".npmrc",
                "artisan", "AGENTS.md", "README.md", "composer.json", "composer.lock", "package.json",
                "package-lock.json", "vite.config.js", "VERSION", "phpunit.xml", "compose.yaml", "Dockerfile", "docs/plan/11-codigo-y-defensa.md")

def source_files():
    yield from (PROJECT / name for name in SOURCE_FILES)
    for directory in SOURCE_DIRS:
        yield from (file for file in (PROJECT / directory).rglob("*") if file.is_file()
                    and not ("bootstrap" in file.parts and "cache" in file.parts and file.name != ".gitignore")
                    and "__pycache__" not in file.parts)
    yield PROJECT / "public" / "index.php"
    yield PROJECT / "public" / ".htaccess"
    for photo in (PROJECT / "public" / "identidad").glob("*.webp"):
        yield photo
    for file in (PROJECT / "storage").rglob(".gitignore"):
        if "testing" not in file.parts:
            yield file

def build(destination, mode):
    portable = mode == "portable"
    name = "Happy-Day-Windows.zip" if portable else "Happy-Day-Codigo-Fuente.zip"
    temporary = destination / (name + ".part")
    files = list(source_files())
    if portable:
        for directory in ("vendor", "public/build", ".runtime/php", ".runtime/pgsql"):
            files.extend(file for file in (PROJECT / directory).rglob("*") if file.is_file()
                         and file.name not in {"php.ini", "PG_VERSION", "postmaster.pid"}
                         and "pgdata" not in file.parts and not file.is_symlink())
        files.extend(PROJECT / path for path in ("Abrir Happy Day.cmd", "Ver acceso real.cmd"))
    with ZipFile(temporary, "w", ZIP_DEFLATED, compresslevel=3) as archive:
        for file in sorted(set(files)):
            if file.is_file() and not file.is_symlink():
                archive.write(file, "Cafeteria Happy Day/" + file.relative_to(PROJECT).as_posix())
        if portable:
            archive.writestr("Cafeteria Happy Day/.runtime/portable.flag", "Instalación local inicializada al abrir.\n")
    target = destination / name
    temporary.replace(target)
    print(f"{target.name} · {target.stat().st_size:,} bytes")

parser = argparse.ArgumentParser()
parser.add_argument("mode", choices=["source", "portable", "both"])
parser.add_argument("destination", type=Path)
args = parser.parse_args()
args.destination.mkdir(parents=True, exist_ok=True)
for kind in ("source", "portable") if args.mode == "both" else (args.mode,):
    build(args.destination, kind)

