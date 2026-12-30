from .features import Features

METHOD = "Pencarian deret sampel berurutan pada atau di atas ambang skala penuh, per kanal"
LIMIT = ("Clipping dapat timbul dari perekaman yang terlalu keras, perangkat, atau kompresi, sehingga tidak otomatis membuktikan "
         "manipulasi. Sinyal yang terpotong lalu dikecilkan volumenya tidak terdeteksi oleh metode ini.")


def analyze(f: Features, level: float, min_run: int, gap: float = 0.05, max_regions: int = 500) -> dict:
    affected = sum(n for _, n, _ in f.clip_runs)
    regions: list[dict] = []
    for start, n, ch in f.clip_runs:
        a, b = start / f.sr, (start + n) / f.sr
        if regions and a - regions[-1]["end"] <= gap:
            r = regions[-1]
            r["end"], r["samples"], r["events"] = max(r["end"], b), r["samples"] + n, r["events"] + 1
            r["channels"] = sorted(set(r["channels"]) | {ch + 1})
        else:
            regions.append({"start": a, "end": b, "samples": n, "events": 1, "channels": [ch + 1]})
    for r in regions:
        r["start"], r["end"] = round(r["start"], 4), round(r["end"], 4)
    total = f.total_samples * f.channels
    return {"method": METHOD, "parameters": {"level": level, "min_run": min_run, "merge_gap_s": gap}, "limitations": LIMIT,
            "affected_samples": affected, "total_samples": total, "percentage": round(100 * affected / total, 6) if total else 0,
            "events": len(f.clip_runs), "region_count": len(regions), "regions": regions[:max_regions], "peak": round(f.peak, 5)}
