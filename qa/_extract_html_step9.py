from pathlib import Path

p = Path(r"C:\xampp\htdocs\tazen_web\html\YuktiOne Tarot Reflection - new journey.html")
lines = p.read_text(encoding="utf-8", errors="ignore").splitlines()

# Print ranges of interest (1-indexed)
ranges = [(140, 175), (255, 275), (315, 335), (420, 450)]
for a, b in ranges:
    print(f"\n===== lines {a}-{b} =====")
    for i in range(a - 1, min(b, len(lines))):
        line = lines[i]
        if "base64" in line:
            print(f"{i+1}: [base64 truncated len={len(line)}]")
        else:
            print(f"{i+1}: {line[:500]}")

# Find deck function
print("\n===== deck-related JS snippets =====")
text = "\n".join(lines)
for needle in ["function deck", "deck=()", "const deck", "$('deck'", "id=\"s6\"", "dBack", "dGrid", "dName", "dKw", "dLine"]:
    idx = text.find(needle)
    print(needle, "->", idx)
