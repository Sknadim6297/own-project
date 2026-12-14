from pathlib import Path
p = Path(r"C:\xampp\htdocs\tazen_web\html\YuktiOne Tarot Reflection - new journey.html")
for i, line in enumerate(p.read_text(encoding="utf-8", errors="ignore").splitlines(), 1):
    if "chip" in line.lower() and "base64" not in line and len(line) < 300:
        print(f"{i}: {line[:240]}")
