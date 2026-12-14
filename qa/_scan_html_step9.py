from pathlib import Path

p = Path(r"C:\xampp\htdocs\tazen_web\html\YuktiOne Tarot Reflection - new journey.html")
keys = ["id=s6", "id=s7", "id=s8", "id=\"s6\"", "id=\"s7\"", "id=\"s8\"", "tDeck", "tHist", "lib", "hist", "renderLib", "openCard", "class=\"bar\"", "Share text", "All 78", "go(6)", "go(7)", "go(8)", "deckGrid", "dDetail"]
for i, line in enumerate(p.open(encoding="utf-8", errors="ignore"), 1):
    if "base64" in line or len(line) > 400:
        continue
    if any(k in line for k in keys):
        print(f"{i}: {line.rstrip()[:240]}")
