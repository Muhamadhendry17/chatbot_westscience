#!/usr/bin/env python3
"""Uji pencarian routing terhadap eastasouth_kb_uji_routing_v1.csv."""

from __future__ import annotations

import csv
import json
from collections import Counter
from pathlib import Path

from cari_kb import BM25Search, KB_PATH, KNOWN_CODES, primary_code, read_rows


TEST_PATH = Path(
    r"C:\laragon\www\wa-chatbot\exports"
    r"\eastasouth_kb_uji_routing_v1 - eastasouth_kb_uji_routing_v1.csv.csv"
)
OUT_DIR = Path(__file__).resolve().parent


def expected_code(raw: str) -> str:
    value = (raw or "").strip()
    if value == "EJCS":
        return "EJECS"
    if value in KNOWN_CODES:
        return value
    if value.startswith("belum ada jurnal Indonesia"):
        return "KHUSUS_ESISCS"
    if value.startswith("tergantung"):
        return "KHUSUS_TERGANTUNG"
    if value.startswith("konfirmasi pengelola"):
        return "KHUSUS_KONFIRMASI"
    return value


def predicted_code(row: dict[str, str], query: str = "") -> str:
    lower = row.get("answer", "").lower()
    lower_query = query.lower()
    if "belum ada jurnal sistem informasi berbahasa indonesia" in lower:
        return "KHUSUS_ESISCS"
    if "belum ada jurnal khusus" in lower or "tidak mau memaksakan" in lower:
        return "KHUSUS_KONFIRMASI"
    if "lintas bidang" in lower or "tidak disebut sebagai scope tersendiri" in lower:
        return "KHUSUS_TERGANTUNG"
    if "mengikuti sudut pandang" in lower:
        return "KHUSUS_TERGANTUNG"
    if (
        "sistem e-commerce" in lower
        and "sisi pemasaran" in lower
        and ("arsitektur" in lower_query or "sistem" in lower_query)
    ):
        return "KHUSUS_TERGANTUNG"

    code = primary_code(row)
    return "EJECS" if code == "EJCS" else (code or "TIDAK_TERBACA")


def main() -> None:
    kb_rows = read_rows(KB_PATH)
    search = BM25Search(kb_rows)

    with TEST_PATH.open("r", encoding="utf-8-sig", newline="") as handle:
        tests = list(csv.DictReader(handle))

    results = []
    for test in tests:
        retrieved = search.search(test["judul_uji"], 5)
        top = retrieved[0][1] if retrieved else None
        expected = expected_code(test["jurnal_utama_bahasa_indonesia"])
        predicted = predicted_code(top, test["judul_uji"]) if top else "TIDAK_ADA_HASIL"

        results.append({
            "test_id": test["test_id"],
            "judul_uji": test["judul_uji"],
            "expected": expected,
            "predicted": predicted,
            "status": "BENAR" if expected == predicted else "SALAH",
            "top1_id": top["id"] if top else "",
            "top1_category": top["category"] if top else "",
            "top1_question": top["question"][:180] if top else "",
            "top1_answer": top["answer"][:260] if top else "",
            "top5": " | ".join(f"{score:.1f}:{row['id']}:{row['category']}" for score, row in retrieved),
        })

    with (OUT_DIR / "hasil_uji_routing.csv").open("w", encoding="utf-8", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=list(results[0].keys()))
        writer.writeheader()
        writer.writerows(results)

    correct = sum(1 for item in results if item["status"] == "BENAR")
    total = len(results)
    accuracy = correct / total * 100 if total else 0.0
    wrong = [item for item in results if item["status"] == "SALAH"]
    confusion = Counter(
        (item["expected"], item["predicted"]) for item in results if item["status"] == "SALAH"
    )

    summary = {
        "jumlah_uji": total,
        "benar": correct,
        "salah": len(wrong),
        "akurasi_persen": round(accuracy, 2),
        "kesalahan": {f"{expected}->{predicted}": count for (expected, predicted), count in confusion.items()},
    }
    (OUT_DIR / "ringkasan_uji_routing.json").write_text(
        json.dumps(summary, ensure_ascii=False, indent=2), encoding="utf-8"
    )

    lines = [
        "# Hasil Uji Routing",
        "",
        f"- Jumlah judul uji: **{total}**",
        f"- Benar: **{correct}**",
        f"- Salah: **{len(wrong)}**",
        f"- Akurasi: **{accuracy:.2f}%**",
        "",
        "## Judul yang salah",
        "",
    ]

    if not wrong:
        lines.append("Tidak ada judul yang salah.")
    else:
        for item in wrong:
            lines += [
                f"### {item['test_id']} — {item['judul_uji']}",
                "",
                f"- Harapan: `{item['expected']}`",
                f"- Prediksi: `{item['predicted']}`",
                f"- Baris teratas: `{item['top1_id']}` ({item['top1_category']})",
                f"- Lima baris: `{item['top5']}`",
                "",
            ]

    (OUT_DIR / "laporan_uji_routing.md").write_text("\n".join(lines), encoding="utf-8")

    print(json.dumps(summary, ensure_ascii=False, indent=2))
    print(f"Laporan: {OUT_DIR / 'laporan_uji_routing.md'}")


if __name__ == "__main__":
    main()
