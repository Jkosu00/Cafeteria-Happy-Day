"""Reduce a los iconos que usa Blade y deriva WebP desde las fotografías originales."""
from pathlib import Path
import re
import shutil

from fontTools import subset
from PIL import Image

root = Path(__file__).resolve().parents[1]
lucide = root / "node_modules" / "lucide-static"
font_output = root / "resources" / "fonts"
font_output.mkdir(exist_ok=True)
used = set()
for path in (root / "resources" / "views").rglob("*.blade.php"):
    template = path.read_text(encoding="utf-8")
    used.update(re.findall(r"[\"']([a-z][a-z0-9-]*)[\"']", template))
css = (lucide / "font" / "lucide.css").read_text(encoding="utf-8")
glyphs = {
    name: character for name, character in re.findall(
        r'\.icon-([a-z0-9-]+)::before \{ content: "\\([a-f0-9]+)"; \}', css
    ) if name in used
}
options = subset.Options()
options.flavor = "woff2"
font = subset.load_font(lucide / "font" / "lucide.ttf", options)
subsetter = subset.Subsetter(options=options)
subsetter.populate(unicodes={int(code, 16) for code in glyphs.values()})
subsetter.subset(font)
subset.save_font(font, font_output / "happyday-icons.woff2", options)
shutil.copyfile(lucide / "LICENSE", font_output / "LICENSE-lucide.txt")
rules = [
    '@font-face{font-family:HappyDayIcons;src:url("../fonts/happyday-icons.woff2") format("woff2");font-display:block}',
    '.icon{font-family:HappyDayIcons;font-style:normal;line-height:1;-webkit-font-smoothing:antialiased}',
]
rules.extend(f'.icon-{name}::before{{content:"\\{code}"}}' for name, code in sorted(glyphs.items()))
(root / "resources" / "css" / "iconos.css").write_text("\n".join(rules) + "\n", encoding="utf-8")
destination = root / "public" / "identidad"
for source in (root / "docs" / "plan" / "identidad").glob("*"):
    if source.suffix not in (".jpeg", ".png"):
        continue
    with Image.open(source) as image:
        settings = {"quality": 82, "method": 6}
        if source.suffix == ".png":
            settings = {"lossless": True, "method": 6}
        image.save(destination / (source.stem + ".webp"), "WEBP", **settings)

