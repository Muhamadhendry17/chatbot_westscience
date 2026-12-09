#!/usr/bin/env python3
"""Pencarian KB Eastasouth memakai BM25 sederhana tanpa dependensi eksternal."""

from __future__ import annotations

import argparse
import csv
import math
import re
from collections import Counter, defaultdict
from pathlib import Path
from typing import Iterable


KB_PATH = Path(
    r"C:\laragon\www\wa-chatbot\exports"
    r"\eastasouth_institute_chatbot_knowledge_base_v6 - "
    r"eastasouth_institute_chatbot_knowledge_base_v6.csv.csv"
)

STOPWORDS = {
    "ada", "adalah", "agar", "akan", "aku", "anda", "apa", "apakah", "atau",
    "bagaimana", "bahwa", "banyak", "bisa", "boleh", "buat", "cara", "dalam",
    "dan", "dapat", "dari", "dengan", "di", "dia", "dong", "gimana", "ini",
    "itu", "jadi", "jika", "juga", "kak", "kalau", "kami", "kamu", "karena",
    "ke", "kita", "kok", "lagi", "mau", "mana", "mengapa", "mengenai", "mereka",
    "min", "mohon", "naskah", "nya", "oleh", "pada", "para", "punya", "saja",
    "saya", "sebagai", "sebuah", "sedang", "seperti", "sih", "sini", "sudah",
    "tanya", "tentang", "terhadap", "tidak", "tolong", "untuk", "ya", "yang",
    "judul", "artikel", "jurnal", "cocok", "rekomendasi", "pilih", "carikan",
    "pengaruh", "analisis", "studi", "kasus", "peran", "dampak", "evaluasi",
    "implementasi", "pengembangan", "penerapan", "efektivitas", "faktor",
}

SYNONYMS = {
    "akuntansi": ["accounting"],
    "keuangan": ["finance", "financial"],
    "manajemen": ["management"],
    "pemasaran": ["marketing"],
    "pajak": ["perpajakan", "tax"],
    "audit": ["auditing", "auditor"],
    "umkm": ["usaha", "mikro", "kecil", "menengah"],
    "bei": ["bursa", "efek", "indonesia"],
    "sdm": ["sumber", "daya", "manusia"],
    "esg": ["sustainability", "keberlanjutan"],
    "sisfo": ["sistem", "informasi"],
    "hci": ["usability", "interaksi", "manusia", "komputer"],
    "iot": ["internet", "things"],
    "ai": ["kecerdasan", "buatan", "artificial", "intelligence"],
    "ml": ["machine", "learning"],
    "lstm": ["machine", "learning", "kecerdasan", "buatan", "data", "mining"],
    "memory": ["machine", "learning", "kecerdasan", "buatan", "data", "mining"],
    "neural": ["machine", "learning", "kecerdasan", "buatan", "data"],
    "cnn": ["machine", "learning", "kecerdasan", "buatan", "data"],
    "svm": ["machine", "learning", "kecerdasan", "buatan", "data"],
    "intelligence": ["sistem", "informasi", "data", "kecerdasan", "buatan"],
    "commerce": ["marketplace"],
    "platform": ["marketplace"],
    "produk": ["marketplace"],
    "penjualan": ["pemasaran", "konsumen", "bisnis"],
    "pelaporan": ["laporan"],
    "siswa": ["pendidikan", "pembelajaran", "sekolah", "guru"],
    "fintech": ["pemasaran", "konsumen", "teknologi", "digital", "adopsi"],
    "pembayaran": ["pemasaran", "konsumen", "digital"],
    "direksi": ["hukum", "bisnis", "perdata", "korporasi", "perseroan"],
    "perseroan": ["hukum", "bisnis", "perdata", "korporasi"],
    "terbatas": ["hukum", "bisnis", "perdata", "korporasi"],
    "korupsi": ["hukum", "pidana", "korporasi"],
    "wanprestasi": ["hukum", "perdata", "bisnis"],
    "perlindungan": ["hukum", "perdata", "konsumen"],
    "penipuan": ["pidana", "hukum", "kriminal"],
    "korban": ["pidana", "hukum"],
    "musik": ["seni", "budaya", "pendidikan"],
    "kreativitas": ["seni", "kreatif", "pendidikan"],
    "prososial": ["psikologi", "sosial", "perilaku"],
    "esteem": ["psikologi", "sosial", "perilaku"],
    "kepribadian": ["psikologi", "sosial"],
    "diabetes": ["kesehatan", "klinis", "keperawatan", "penyakit"],
    "melitus": ["kesehatan", "klinis", "keperawatan", "penyakit"],
    "lansia": ["kesehatan", "sosial", "keperawatan"],
    "nanopartikel": ["teknik", "sains", "pertanian", "kimia", "fisika"],
    "fotokatalis": ["teknik", "sains", "pertanian", "kimia", "fisika"],
}

CATEGORY_BOOST = {
    "routing_aturan": 1.90,
    "routing_bidang": 1.75,
    "routing_prodi": 1.70,
    "routing_topik": 1.65,
    "routing_pembeda": 1.50,
    "fokus_scope": 1.15,
    "topik_scope": 1.10,
    "kesesuaian_naskah": 1.05,
}

KNOWN_CODES = {
    "ESLHR", "ESMB", "ESAF", "ESEE", "ESLE", "ESISCS", "ESSSH",
    "SHH", "SMB", "SAK", "SEK", "SPP", "SISH",
    "EJECS", "EJPCS", "EJIMCS", "EJINCS",
}

OBJECT_PATTERNS = [
    r"\b(?:pada|di|dalam|untuk|sektor)?\s*perusahaan manufaktur(?: yang terdaftar di bei)?\b",
    r"\bperusahaan tercatat di (?:bursa efek indonesia|bei)\b",
    r"\b(?:yang )?terdaftar di (?:bursa efek indonesia|bei)\b",
    r"\b(?:di )?bei\b",
    r"\bsektor perbankan\b",
    r"\bperusahaan perbankan\b",
    r"\bperbankan\b",
    r"\bumkm(?:\s+(?:kuliner|makanan|toko kelontong))?\b",
    r"\bperusahaan menengah\b",
    r"\bperusahaan daerah\b",
    r"\bperusahaan properti\b",
    r"\bperusahaan energi\b",
    r"\bperusahaan tercatat\b",
    r"\bsekolah dasar\b",
    r"\bsekolah\b",
    r"\bdesa\b",
    r"\brumah sakit\b",
]


def strip_object_phrases(text: str) -> str:
    result = text
    for pattern in OBJECT_PATTERNS:
        result = re.sub(pattern, " ", result, flags=re.IGNORECASE)
    return re.sub(r"\s+", " ", result).strip()


def read_rows(path: Path) -> list[dict[str, str]]:
    with path.open("r", encoding="utf-8-sig", newline="") as handle:
        return list(csv.DictReader(handle))


def basic_words(text: str) -> list[str]:
    text = (text or "").lower()
    text = re.sub(r"[^0-9a-zA-ZÀ-ÿ]+", " ", text)
    return [word for word in text.split() if len(word) >= 2]


def tokenize(text: str) -> list[str]:
    words = [word for word in basic_words(text) if word not in STOPWORDS]
    tokens: list[str] = []

    for word in words:
        tokens.append(word)
        for synonym in SYNONYMS.get(word, []):
            if synonym not in STOPWORDS:
                tokens.append(synonym)

    for size in (2, 3):
        for index in range(0, len(words) - size + 1):
            tokens.append("_".join(words[index:index + size]))

    return tokens


def row_text(row: dict[str, str]) -> str:
    return " ".join([
        row.get("journal_code", ""),
        row.get("journal_name", ""),
        row.get("category", ""),
        row.get("question", ""),
        row.get("answer", ""),
        row.get("keywords", ""),
    ])


class BM25Search:
    def __init__(self, rows: list[dict[str, str]], k1: float = 1.5, b: float = 0.75):
        self.rows = rows
        self.k1 = k1
        self.b = b
        self.docs = [Counter(tokenize(row_text(row))) for row in rows]
        self.doc_len = [sum(doc.values()) for doc in self.docs]
        self.avgdl = sum(self.doc_len) / max(1, len(self.doc_len))
        self.df: Counter[str] = Counter()

        for doc in self.docs:
            self.df.update(doc.keys())

        self.n = len(rows)
        self.idf = {
            term: math.log(1 + (self.n - freq + 0.5) / (freq + 0.5))
            for term, freq in self.df.items()
        }

    def score(self, query: str, guard_ratio: float = 0.18) -> list[tuple[float, int]]:
        lower_query = query.lower()
        question_markers = {
            "apa", "apakah", "bagaimana", "kenapa", "mengapa", "mana", "dimana",
            "berapa", "kapan", "cocok", "rekomendasi", "saran", "aturan", "panduan",
        }
        basic_query = basic_words(query)
        word_count = len(basic_query)
        title_like = "berjudul" in lower_query or "judul:" in lower_query or (
            word_count >= 5 and not any(word in question_markers for word in basic_query)
        )

        search_query = strip_object_phrases(query) if title_like else query
        if not search_query:
            search_query = query
        query_tokens = tokenize(search_query)
        query_counts = Counter(query_tokens)

        category_boost = dict(CATEGORY_BOOST)
        if title_like:
            category_boost["routing_aturan"] = 0.80
            category_boost["routing_topik"] = 1.85
            category_boost["routing_prodi"] = 1.75
            category_boost["routing_pembeda"] = 1.60

        normalized_title = " ".join(basic_query)
        scored: list[tuple[float, int]] = []

        for index, doc in enumerate(self.docs):
            score = 0.0
            norm = self.k1 * (1 - self.b + self.b * self.doc_len[index] / max(1.0, self.avgdl))

            for term, qf in query_counts.items():
                tf = doc.get(term, 0)
                if tf == 0:
                    continue
                query_weight = 1 + math.log(qf)
                score += query_weight * self.idf.get(term, 0.0) * (tf * (self.k1 + 1)) / (tf + norm)

            if score <= 0:
                continue

            if title_like and len(normalized_title) >= 24:
                row_question = " ".join(basic_words(self.rows[index].get("question", "")))
                if normalized_title in row_question:
                    score *= 1.60

            category = self.rows[index].get("category", "")
            score *= category_boost.get(category, 0.95)
            scored.append((score, index))

        if not scored:
            return []

        scored.sort(reverse=True)
        if not title_like:
            return scored

        top_score = scored[0][0]
        cutoff = top_score * guard_ratio
        primary_categories = {
            "routing_topik", "routing_prodi", "routing_bidang", "routing_pembeda",
        }
        primary = [
            item for item in scored
            if self.rows[item[1]]["category"] in primary_categories and item[0] >= cutoff
        ]
        rules = [
            item for item in scored
            if self.rows[item[1]]["category"] == "routing_aturan" and item[0] >= cutoff
        ]
        others = [
            item for item in scored
            if item not in primary and item not in rules and item[0] >= cutoff
        ]
        focus = [
            item for item in others
            if self.rows[item[1]]["category"] in ("fokus_scope", "topik_scope")
        ]
        rest = [item for item in others if item not in focus]
        return primary + rules + focus + rest

    def search(self, query: str, limit: int = 5) -> list[tuple[float, dict[str, str]]]:
        return [(score, self.rows[index]) for score, index in self.score(query)[:limit]]


def primary_code(row: dict[str, str]) -> str | None:
    answer = row.get("answer", "")
    patterns = [
        r"naskah berbahasa Indonesia[^.]{0,120}?arahan(?:nya| awalnya|nya awalnya)?[^.]{0,60}?\b([A-Z]{2,6})\b",
        r"bahasa Indonesia[^.]{0,120}?\b(SAK|SMB|SEK|SPP|SHH|SISH|EJECS|EJPCS|EJIMCS|EJINCS)\b",
        r"arahan(?:nya| awalnya|nya awalnya)?\s*[:\-]?\s*\b([A-Z]{2,6})\b",
    ]

    for pattern in patterns:
        match = re.search(pattern, answer, flags=re.IGNORECASE)
        if match:
            code = match.group(1).upper()
            if code in KNOWN_CODES:
                return code

    if row.get("journal_code") in KNOWN_CODES:
        return row["journal_code"]

    for code in re.findall(r"\b[A-Z]{2,6}\b", answer):
        if code in KNOWN_CODES:
            return code

    return None


def main() -> None:
    parser = argparse.ArgumentParser(description="Cari 5 baris KB paling relevan.")
    parser.add_argument("query", nargs="+", help="Pertanyaan atau judul naskah")
    parser.add_argument("--limit", type=int, default=5)
    args = parser.parse_args()

    rows = read_rows(KB_PATH)
    search = BM25Search(rows)
    query = " ".join(args.query)

    for rank, (score, row) in enumerate(search.search(query, args.limit), start=1):
        print(f"{rank}. {row['id']} | {row['category']} | {row['journal_code']} | skor={score:.3f}")
        print(f"   {row['question']}")
        print(f"   {row['answer'][:300]}")


if __name__ == "__main__":
    main()
