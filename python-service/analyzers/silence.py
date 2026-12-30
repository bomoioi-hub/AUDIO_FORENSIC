import numpy as np

from .features import Features, runs

METHOD = "Energi RMS per frame 10 ms di bawah ambang selama durasi minimum; sampel nol digital dihitung terpisah"
LIMIT = ("Ambang yang sama dapat memberi hasil berbeda pada rekaman berisik. Hening dapat berasal dari jeda bicara, fitur penekan "
         "hening perangkat, atau penyuntingan, sehingga perlu didengarkan oleh pemeriksa.")


def analyze(f: Features, threshold_db: float, min_duration: float) -> dict:
    t = f.hop / f.sr
    regions = []
    for a, b in runs(f.rms_db < threshold_db):
        if (b - a) * t < min_duration:
            continue
        regions.append({"start": round(a * t, 3), "end": round(min(b * t, f.duration), 3), "duration": round((b - a) * t, 3),
                        "mean_db": round(float(f.rms_db[a:b].mean()), 2),
                        "energy_before_db": round(float(f.rms_db[max(0, a - 10):a].mean()), 2) if a else None,
                        "energy_after_db": round(float(f.rms_db[b:b + 10].mean()), 2) if b < len(f.rms_db) else None})
    zero = [{"start": round(a / f.sr, 4), "end": round((a + n) / f.sr, 4), "duration": round(n / f.sr, 4)} for a, n in f.zero_runs]
    total = sum(r["duration"] for r in regions)
    return {"method": METHOD, "limitations": LIMIT, "parameters": {"threshold_db": threshold_db, "min_duration_s": min_duration},
            "count": len(regions), "total_duration": round(total, 3), "percentage": round(100 * total / f.duration, 2) if f.duration else 0,
            "regions": regions[:1000], "digital_zero": zero[:1000]}
