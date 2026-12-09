#!/usr/bin/env python3
"""Analisis struktur dan kualitas KB Eastasouth tanpa mengubah CSV asli."""

from __future__ import annotations

import csv
import json
import re
from collections import Counter, defaultdict
from pathlib import Path

from cari_kb import KB_PATH, KNOWN_CODES, read_rows


OUT_DIR = Path(__file__).resolve().parent
REQUIRED = [
    "id", "publisher", "portal", "journal_code", "journal_name", "category",
    "question", "answer", "keywords", "source_url", "verified_on", "verification_status",
]
MONTHS = [
    "Januari", "Februari", "Maret", "April", "Mei", "Juni", "Juli",
    "Agustus", "September", "Oktober", "November", "Desember",
]
STANDARD_STATUS = {
    "terverifikasi", "panduan_aman", "perlu_konfirmasi", "belum_tersedia",
    "terverifikasi_dari_pengumuman",
}


def norm_text(value: str) -> str:
    return re.sub(r"\s+", " ", (value or "").strip())


def rupiah_values(answer: str) -> set[str]:
    values = set()
    for match in re.findall(r"\bRp\s?([\d][\d.,]*)", answer, flags=re.IGNORECASE):
        clean = match.replace(".", "").replace(",", ".")
        try:
            values.add(f"{float(clean):.0f}")
        except ValueError:
            continue
    return values


def usd_values(answer: str) -> set[str]:
    values = set()
    for match in re.findall(r"\bUSD\s?([\d][\d.,]*)", answer, flags=re.IGNORECASE):
        clean = match.replace(",", ".")
        try:
            values.add(f"{float(clean):.2f}")
        except ValueError:
            continue
    return values


def language_values(answer: str) -> set[str]:
    values = set()
    lower = answer.lower()
    if "bahasa indonesia" in lower or "indonesia atau inggris" in lower:
        values.add("Indonesia")
    if "bahasa inggris" in lower or "indonesia atau inggris" in lower:
        values.add("Inggris")
    return values


def month_values(answer: str) -> set[str]:
    lower = answer.lower()
    return {month for month in MONTHS if month.lower() in lower}


def sinta_values(answer: str) -> set[str]:
    return {value for value in re.findall(r"\bSINTA\s?(\d+)\b", answer, flags=re.IGNORECASE)}


def write_csv(path: Path, fieldnames: list[str], rows: list[dict[str, object]]) -> None:
    with path.open("w", encoding="utf-8", newline="") as handle:
        writer = csv.DictWriter(handle, fieldnames=fieldnames)
        writer.writeheader()
        writer.writerows(rows)


def main() -> None:
    rows = read_rows(KB_PATH)
    ids = [row["id"] for row in rows]
    id_counts = Counter(ids)

    portal_counts = Counter(row["portal"] for row in rows)
    code_counts = Counter(row["journal_code"] for row in rows)
    category_counts = Counter(row["category"] for row in rows)
    status_counts = Counter(row["verification_status"] for row in rows)

    empty_required: dict[str, list[str]] = {}
    for column in REQUIRED:
        missing = [row["id"] for row in rows if not row[column].strip()]
        if missing:
            empty_required[column] = missing

    empty_months = [
        row["id"] for row in rows
        if not row["bulan_terbit"].strip() and row["journal_code"] != "ALL"
    ]

    odd_status = [
        {"id": row["id"], "journal_code": row["journal_code"], "status": row["verification_status"]}
        for row in rows if row["verification_status"] not in STANDARD_STATUS
    ]

    status_by_journal: dict[str, dict[str, list[str]]] = defaultdict(lambda: defaultdict(list))
    for row in rows:
        if row["verification_status"] in ("perlu_konfirmasi", "belum_tersedia"):
            status_by_journal[row["journal_code"]][row["verification_status"]].append(row["id"])

    status_rows = []
    for code in sorted(status_by_journal):
        for status in ("perlu_konfirmasi", "belum_tersedia"):
            found = status_by_journal[code].get(status, [])
            if found:
                status_rows.append({
                    "journal_code": code,
                    "status": status,
                    "jumlah": len(found),
                    "id": ", ".join(found),
                })

    contradictions = []
    category_checks = {
        "APC": ("apc", lambda answer: {"Rp:" + value for value in rupiah_values(answer)} | {"USD:" + value for value in usd_values(answer)}),
        "bahasa": ("bahasa", language_values),
        "jadwal": ("bulan_terbit", month_values),
        "SINTA": ("sinta", sinta_values),
    }

    for label, (category, extractor) in category_checks.items():
        by_journal: dict[str, list[tuple[dict[str, str], frozenset[str]]]] = defaultdict(list)
        for row in rows:
            if row["category"] != category:
                continue
            values = frozenset(extractor(row["answer"]))
            if not values:
                continue

            if label == "APC":
                rp = rupiah_values(row["answer"])
                usd = usd_values(row["answer"])
                if len(rp) > 1 or len(usd) > 1:
                    contradictions.append({
                        "jenis": "APC (satu jawaban menyebut beberapa nominal)",
                        "journal_code": row["journal_code"],
                        "nilai": " | ".join(sorted(values)),
                        "id": row["id"],
                        "status": row["verification_status"],
                    })

            by_journal[row["journal_code"]].append((row, values))

        for code, found in by_journal.items():
            unique = sorted({tuple(sorted(values)) for _, values in found})
            if len(unique) <= 1:
                continue

            has_disjoint = any(
                left.isdisjoint(right)
                for index, (_, left) in enumerate(found)
                for _, right in found[index + 1:]
            )
            if not has_disjoint:
                continue

            contradictions.append({
                "jenis": label,
                "journal_code": code,
                "nilai": " | ".join(";".join(values) for values in unique),
                "id": ", ".join(row["id"] for row, _ in found),
                "status": ", ".join(sorted({row["verification_status"] for row, _ in found})),
            })

    merged_contradictions: dict[tuple[str, str], dict[str, str]] = {}
    for item in contradictions:
        key = (item["jenis"], item["journal_code"])
        if key not in merged_contradictions:
            merged_contradictions[key] = dict(item)
            continue
        current = merged_contradictions[key]
        current["nilai"] = " | ".join(sorted(set(current["nilai"].split(" | ")) | set(item["nilai"].split(" | "))))
        current["id"] = ", ".join(sorted(set(current["id"].split(", ")) | set(item["id"].split(", "))))
        current["status"] = ", ".join(sorted(set(current["status"].split(", ")) | set(item["status"].split(", "))))
    contradictions = list(merged_contradictions.values())

    status_note = [
        {
            "journal_code": row["journal_code"],
            "status": row["verification_status"],
            "id": row["id"],
        }
        for row in rows
        if row["category"] == "apc" and row["verification_status"] != "terverifikasi"
    ]

    summary = {
        "file": str(KB_PATH),
        "jumlah_baris": len(rows),
        "jumlah_kolom": len(rows[0]) if rows else 0,
        "kolom": list(rows[0].keys()) if rows else [],
        "per_portal": dict(portal_counts),
        "per_journal_code": dict(code_counts),
        "per_category": dict(category_counts.most_common()),
        "per_verification_status": dict(status_counts),
        "id_duplikat": {key: value for key, value in id_counts.items() if value > 1},
        "kolom_wajib_kosong": empty_required,
        "bulan_terbit_kosong_non_ALL": empty_months,
        "status_tidak_baku": odd_status,
        "status_per_jurnal": status_rows,
        "apc_status_bukan_terverifikasi": status_note,
        "kontradiksi": contradictions,
    }

    (OUT_DIR / "ringkasan_data.json").write_text(
        json.dumps(summary, ensure_ascii=False, indent=2), encoding="utf-8"
    )

    write_csv(
        OUT_DIR / "status_per_jurnal.csv",
        ["journal_code", "status", "jumlah", "id"],
        status_rows,
    )

    write_csv(
        OUT_DIR / "apc_status_bukan_terverifikasi.csv",
        ["journal_code", "status", "id"],
        status_note,
    )

    write_csv(
        OUT_DIR / "temuan_kontradiksi.csv",
        ["jenis", "journal_code", "nilai", "id", "status"],
        contradictions,
    )

    routing_categories = [
        "routing_topik", "routing_prodi", "routing_bidang",
        "routing_pembeda", "routing_aturan",
    ]
    routing_counts = {name: category_counts.get(name, 0) for name in routing_categories}

    lines = [
        "# Laporan Analisis KB Eastasouth v6",
        "",
        f"Sumber: `{KB_PATH.name}`",
        "",
        "## 1. Struktur file",
        "",
        f"- Jumlah baris data: **{len(rows)}**",
        f"- Jumlah kolom: **{len(rows[0]) if rows else 0}**",
        f"- ID duplikat: **{len(summary['id_duplikat'])}**",
        "",
        "### Jumlah per portal",
        "",
        "| Portal | Jumlah |",
        "|---|---:|",
    ]
    lines += [f"| {name} | {count} |" for name, count in portal_counts.most_common()]

    lines += ["", "### Jumlah per journal_code", "", "| journal_code | Jumlah |", "|---|---:|"]
    lines += [f"| {name} | {count} |" for name, count in code_counts.most_common()]

    lines += ["", "### Jumlah per verification_status", "", "| Status | Jumlah |", "|---|---:|"]
    lines += [f"| {name} | {count} |" for name, count in status_counts.most_common()]

    lines += [
        "",
        "### Jumlah per category (kategori utama)",
        "",
        "| Category | Jumlah |",
        "|---|---:|",
    ]
    for name, count in category_counts.most_common():
        if name.startswith("routing_") or name in ("fokus_scope", "topik_scope"):
            lines.append(f"| {name} | {count} |")

    lines += ["", "## 2. Temuan kualitas data", ""]
    lines.append(f"- `id` duplikat: **{len(summary['id_duplikat'])}**.")
    if empty_required:
        lines.append("- Kolom wajib yang kosong:")
        for column, missing in empty_required.items():
            lines.append(f"  - `{column}`: {len(missing)} baris -> {', '.join(missing)}")
    else:
        lines.append("- Tidak ada kolom wajib yang kosong.")

    if empty_months:
        lines.append(f"- `bulan_terbit` kosong pada baris non-ALL: {', '.join(empty_months)}")
    else:
        lines.append("- `bulan_terbit` kosong hanya pada baris `journal_code=ALL` (sesuai desain).")

    if odd_status:
        lines.append("- Nilai `verification_status` tidak baku:")
        for item in odd_status:
            lines.append(f"  - {item['id']} ({item['journal_code']}): `{item['status']}`")

    lines += [
        "",
        "### Status perlu_konfirmasi / belum_tersedia per jurnal",
        "",
        "| journal_code | Status | Jumlah | ID |",
        "|---|---|---:|---|",
    ]
    for item in status_rows:
        lines.append(f"| {item['journal_code']} | {item['status']} | {item['jumlah']} | {item['id']} |")

    lines += [
        "",
        "### Kontradiksi nilai per jurnal",
        "",
    ]
    if contradictions:
        lines.append("| Jenis | Jurnal | Nilai yang berbeda | ID |")
        lines.append("|---|---|---|---|")
        for item in contradictions:
            lines.append(f"| {item['jenis']} | {item['journal_code']} | {item['nilai'].replace(' | ', '; ')} | {item['id']} |")
    else:
        lines.append("Tidak ditemukan beberapa nilai berbeda untuk kategori APC, bahasa, jadwal, dan SINTA pada jurnal yang sama.")

    lines += [
        "",
        "Catatan: status `perlu_konfirmasi` pada APC berarti nominal sudah tercatat, tetapi masih ada versi informasi lain yang belum dikunci. Nominal tidak boleh ditebak.",
        "",
        "## 3. Kategori routing",
        "",
        "| Category | Jumlah | Fungsi |",
        "|---|---:|---|",
        f"| routing_topik | {routing_counts['routing_topik']} | Mencocokkan topik/variabel utama judul ke bidang jurnal. |",
        f"| routing_prodi | {routing_counts['routing_prodi']} | Mencocokkan asal prodi penulis ke bidang jurnal. |",
        f"| routing_bidang | {routing_counts['routing_bidang']} | Menjawab pertanyaan bidang secara umum, termasuk pilihan bahasa. |",
        f"| routing_pembeda | {routing_counts['routing_pembeda']} | Membedakan jurnal yang beririsan, misalnya SAK vs SEK. |",
        f"| routing_aturan | {routing_counts['routing_aturan']} | Aturan tetap: objek vs variabel utama, konsistensi, bahasa, jangan menjanjikan diterima. |",
        "",
        "Urutan praktisnya: tentukan variabel/topik utama judul, abaikan objek/lokasi, cocokkan ke bidang, lalu pilih jurnal Indonesia atau Inggris sesuai bahasa naskah. Baris `routing_*` harus dibaca sebelum `fokus_scope` dan `topik_scope`.",
        "",
        "## 4. Contoh hasil pencarian",
        "",
        "Jalankan:",
        "",
        "```powershell",
        "python analisis_kb/cari_kb.py \"Pengaruh Kualitas Laporan Keuangan terhadap Nilai Perusahaan pada Perusahaan Manufaktur yang Terdaftar di BEI\"",
        "```",
        "",
        "## 5. File hasil",
        "",
        "- `ringkasan_data.json` - seluruh angka dan temuan mentah.",
        "- `status_per_jurnal.csv` - daftar ID berstatus perlu_konfirmasi/belum_tersedia.",
        "- `apc_status_bukan_terverifikasi.csv` - status APC yang belum terverifikasi.",
        "- `temuan_kontradiksi.csv` - hasil deteksi kontradiksi APC/bahasa/jadwal/SINTA.",
        "- `hasil_uji_routing.csv` - hasil uji 57 judul.",
    ]

    (OUT_DIR / "laporan_analisis.md").write_text("\n".join(lines), encoding="utf-8")

    print(f"Baris: {len(rows)}")
    print(f"ID duplikat: {len(summary['id_duplikat'])}")
    print(f"Kolom wajib kosong: {empty_required}")
    print(f"Status perlu_konfirmasi/belum_tersedia: {sum(item['jumlah'] for item in status_rows)}")
    print(f"Kontradiksi terdeteksi: {len(contradictions)}")
    print(f"Laporan: {OUT_DIR / 'laporan_analisis.md'}")


if __name__ == "__main__":
    main()
