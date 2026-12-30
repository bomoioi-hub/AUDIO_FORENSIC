CATEGORIES = {
    "none": "Tidak ditemukan indikasi oleh metode yang digunakan",
    "review": "Terdapat indikasi yang memerlukan pemeriksaan",
    "inconclusive": "Tidak dapat disimpulkan",
    "expert": "Memerlukan validasi ahli",
}


def finding(type_: str, label: str, start, end, method: str, parameters: dict, evidence: dict, limitations: str,
            category: str = "review") -> dict:
    return {"type": type_, "label": label, "start": None if start is None else round(float(start), 3),
            "end": None if end is None else round(float(end), 3), "method": method, "parameters": parameters,
            "evidence": evidence, "limitations": limitations, "category": category, "category_label": CATEGORIES[category]}
