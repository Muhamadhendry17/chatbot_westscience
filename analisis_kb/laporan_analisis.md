# Laporan Analisis KB Eastasouth v6

Sumber: `eastasouth_institute_chatbot_knowledge_base_v6 - eastasouth_institute_chatbot_knowledge_base_v6.csv.csv`

## 1. Struktur file

- Jumlah baris data: **2625**
- Jumlah kolom: **14**
- ID duplikat: **0**

### Jumlah per portal

| Portal | Jumlah |
|---|---:|
| Eastasouth Institute | 853 |
| Eastasouth Scientific Journals | 774 |
| Sanskara Journals | 598 |
| Eastasouth Journals of Community Service | 400 |

### Jumlah per journal_code

| journal_code | Jumlah |
|---|---:|
| ALL | 853 |
| ESISCS | 113 |
| ESLE | 111 |
| ESSSH | 111 |
| ESMB | 110 |
| ESAF | 110 |
| ESEE | 110 |
| ESLHR | 109 |
| SMB | 100 |
| SAK | 100 |
| SEK | 100 |
| SPP | 100 |
| SISH | 100 |
| EJECS | 100 |
| EJPCS | 100 |
| EJIMCS | 100 |
| EJINCS | 100 |
| SHH | 98 |

### Jumlah per verification_status

| Status | Jumlah |
|---|---:|
| terverifikasi | 1374 |
| panduan_aman | 908 |
| perlu_konfirmasi | 243 |
| belum_tersedia | 58 |
| terverifikasi_dari_pengumuman | 39 |
| terverifikasi untuk periode; bulan pasti tidak dicantumkan | 3 |

### Jumlah per category (kategori utama)

| Category | Jumlah |
|---|---:|
| routing_topik | 255 |
| topik_scope | 137 |
| routing_prodi | 92 |
| fokus_scope | 51 |
| routing_pembeda | 22 |
| routing_aturan | 18 |
| routing_bidang | 16 |

## 2. Temuan kualitas data

- `id` duplikat: **0**.
- Kolom wajib yang kosong:
  - `source_url`: 1 baris -> KB-2222
- `bulan_terbit` kosong hanya pada baris `journal_code=ALL` (sesuai desain).
- Nilai `verification_status` tidak baku:
  - KB-0715 (SHH): `terverifikasi untuk periode; bulan pasti tidak dicantumkan`
  - KB-1438 (SHH): `terverifikasi untuk periode; bulan pasti tidak dicantumkan`
  - KB-1439 (SHH): `terverifikasi untuk periode; bulan pasti tidak dicantumkan`

### Status perlu_konfirmasi / belum_tersedia per jurnal

| journal_code | Status | Jumlah | ID |
|---|---|---:|---|
| ALL | belum_tersedia | 1 | KB-0012 |
| EJECS | perlu_konfirmasi | 14 | KB-0570, KB-0576, KB-0578, KB-0581, KB-0588, KB-0589, KB-1792, KB-1793, KB-1814, KB-1815, KB-1818, KB-1819, KB-1824, KB-1825 |
| EJECS | belum_tersedia | 6 | KB-0571, KB-0572, KB-1796, KB-1797, KB-1826, KB-1827 |
| EJIMCS | perlu_konfirmasi | 14 | KB-0648, KB-0654, KB-0656, KB-0659, KB-0666, KB-0667, KB-1912, KB-1913, KB-1934, KB-1935, KB-1938, KB-1939, KB-1944, KB-1945 |
| EJIMCS | belum_tersedia | 3 | KB-0650, KB-1946, KB-1947 |
| EJINCS | perlu_konfirmasi | 14 | KB-0687, KB-0693, KB-0695, KB-0698, KB-0705, KB-0706, KB-1972, KB-1973, KB-1994, KB-1995, KB-1998, KB-1999, KB-2004, KB-2005 |
| EJINCS | belum_tersedia | 3 | KB-0689, KB-2006, KB-2007 |
| EJPCS | perlu_konfirmasi | 14 | KB-0609, KB-0615, KB-0617, KB-0620, KB-0627, KB-0628, KB-1852, KB-1853, KB-1874, KB-1875, KB-1878, KB-1879, KB-1884, KB-1885 |
| EJPCS | belum_tersedia | 3 | KB-0611, KB-1886, KB-1887 |
| ESAF | perlu_konfirmasi | 16 | KB-0119, KB-0120, KB-0121, KB-0131, KB-0135, KB-0141, KB-1100, KB-1101, KB-1102, KB-1103, KB-1104, KB-1105, KB-1132, KB-1133, KB-1138, KB-1139 |
| ESAF | belum_tersedia | 3 | KB-0132, KB-1134, KB-1135 |
| ESEE | perlu_konfirmasi | 19 | KB-0161, KB-0162, KB-0163, KB-0164, KB-0174, KB-0178, KB-0184, KB-1166, KB-1167, KB-1168, KB-1169, KB-1170, KB-1171, KB-1182, KB-1183, KB-1198, KB-1199, KB-1204, KB-1205 |
| ESEE | belum_tersedia | 3 | KB-0175, KB-1200, KB-1201 |
| ESISCS | perlu_konfirmasi | 16 | KB-0252, KB-0253, KB-0254, KB-0264, KB-0268, KB-0274, KB-1298, KB-1299, KB-1300, KB-1301, KB-1302, KB-1303, KB-1330, KB-1331, KB-1336, KB-1337 |
| ESISCS | belum_tersedia | 6 | KB-0255, KB-0265, KB-1304, KB-1305, KB-1332, KB-1333 |
| ESLE | perlu_konfirmasi | 19 | KB-0204, KB-0206, KB-0207, KB-0208, KB-0218, KB-0222, KB-0228, KB-1232, KB-1233, KB-1234, KB-1235, KB-1236, KB-1237, KB-1246, KB-1247, KB-1264, KB-1265, KB-1270, KB-1271 |
| ESLE | belum_tersedia | 6 | KB-0205, KB-0219, KB-1248, KB-1249, KB-1266, KB-1267 |
| ESLHR | perlu_konfirmasi | 16 | KB-0033, KB-0034, KB-0035, KB-0045, KB-0049, KB-0055, KB-0968, KB-0969, KB-0970, KB-0971, KB-0972, KB-0973, KB-1000, KB-1001, KB-1006, KB-1007 |
| ESLHR | belum_tersedia | 3 | KB-0046, KB-1002, KB-1003 |
| ESMB | perlu_konfirmasi | 16 | KB-0076, KB-0077, KB-0078, KB-0088, KB-0092, KB-0098, KB-1034, KB-1035, KB-1036, KB-1037, KB-1038, KB-1039, KB-1066, KB-1067, KB-1072, KB-1073 |
| ESMB | belum_tersedia | 3 | KB-0089, KB-1068, KB-1069 |
| ESSSH | perlu_konfirmasi | 16 | KB-0296, KB-0297, KB-0298, KB-0308, KB-0312, KB-0318, KB-1364, KB-1365, KB-1366, KB-1367, KB-1368, KB-1369, KB-1396, KB-1397, KB-1402, KB-1403 |
| ESSSH | belum_tersedia | 6 | KB-0299, KB-0309, KB-1370, KB-1371, KB-1398, KB-1399 |
| SAK | perlu_konfirmasi | 13 | KB-0416, KB-0422, KB-0424, KB-0427, KB-0433, KB-1552, KB-1553, KB-1574, KB-1575, KB-1578, KB-1579, KB-1584, KB-1585 |
| SAK | belum_tersedia | 3 | KB-0418, KB-1586, KB-1587 |
| SEK | perlu_konfirmasi | 10 | KB-0455, KB-0461, KB-0466, KB-0472, KB-1612, KB-1613, KB-1634, KB-1635, KB-1644, KB-1645 |
| SHH | perlu_konfirmasi | 13 | KB-0332, KB-0338, KB-0344, KB-0349, KB-0355, KB-1432, KB-1433, KB-1440, KB-1441, KB-1454, KB-1455, KB-1464, KB-1465 |
| SISH | perlu_konfirmasi | 10 | KB-0533, KB-0539, KB-0544, KB-0550, KB-1732, KB-1733, KB-1754, KB-1755, KB-1764, KB-1765 |
| SISH | belum_tersedia | 9 | KB-0530, KB-0534, KB-0535, KB-1736, KB-1737, KB-1746, KB-1747, KB-1766, KB-1767 |
| SMB | perlu_konfirmasi | 10 | KB-0377, KB-0383, KB-0388, KB-0394, KB-1492, KB-1493, KB-1514, KB-1515, KB-1524, KB-1525 |
| SPP | perlu_konfirmasi | 13 | KB-0488, KB-0494, KB-0500, KB-0505, KB-0511, KB-1672, KB-1673, KB-1680, KB-1681, KB-1694, KB-1695, KB-1704, KB-1705 |

### Kontradiksi nilai per jurnal

| Jenis | Jurnal | Nilai yang berbeda | ID |
|---|---|---|---|
| APC (satu jawaban menyebut beberapa nominal) | ESLHR | Rp:200000; Rp:500000 | KB-0033, KB-0968 |

Catatan: status `perlu_konfirmasi` pada APC berarti nominal sudah tercatat, tetapi masih ada versi informasi lain yang belum dikunci. Nominal tidak boleh ditebak.

## 3. Kategori routing

| Category | Jumlah | Fungsi |
|---|---:|---|
| routing_topik | 255 | Mencocokkan topik/variabel utama judul ke bidang jurnal. |
| routing_prodi | 92 | Mencocokkan asal prodi penulis ke bidang jurnal. |
| routing_bidang | 16 | Menjawab pertanyaan bidang secara umum, termasuk pilihan bahasa. |
| routing_pembeda | 22 | Membedakan jurnal yang beririsan, misalnya SAK vs SEK. |
| routing_aturan | 18 | Aturan tetap: objek vs variabel utama, konsistensi, bahasa, jangan menjanjikan diterima. |

Urutan praktisnya: tentukan variabel/topik utama judul, abaikan objek/lokasi, cocokkan ke bidang, lalu pilih jurnal Indonesia atau Inggris sesuai bahasa naskah. Baris `routing_*` harus dibaca sebelum `fokus_scope` dan `topik_scope`.

## 4. Contoh hasil pencarian

Jalankan:

```powershell
python analisis_kb/cari_kb.py "Pengaruh Kualitas Laporan Keuangan terhadap Nilai Perusahaan pada Perusahaan Manufaktur yang Terdaftar di BEI"
```

## 5. File hasil

- `ringkasan_data.json` - seluruh angka dan temuan mentah.
- `status_per_jurnal.csv` - daftar ID berstatus perlu_konfirmasi/belum_tersedia.
- `apc_status_bukan_terverifikasi.csv` - status APC yang belum terverifikasi.
- `temuan_kontradiksi.csv` - hasil deteksi kontradiksi APC/bahasa/jadwal/SINTA.
- `hasil_uji_routing.csv` - hasil uji 57 judul.