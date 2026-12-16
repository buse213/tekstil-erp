# Mini ERP

Merkez deposu ve mağazaları olan bir tekstil firmasının **satınalma, stok, satış, mağaza, muhasebe ve ödeme** süreçlerini uçtan uca yöneten küçük bir ERP. ERP mantığını, özellikle SAP'deki modüllerin birbirine nasıl bağlandığını öğrenmek için Laravel ile geliştirildi.

![Panel](docs/panel.png)

## Neyi çözüyor?

Depocu mal girişi yaptığında stok artar ve muhasebe kaydı kendiliğinden oluşur. Kimse aynı bilgiyi ikinci kez girmez.

```mermaid
flowchart LR
    subgraph P2P["Satınalma"]
        A[Sipariş] --> B[Mal girişi] --> C[Satıcı faturası] --> D[Ödeme]
    end
    subgraph O2C["Satış"]
        E[Sipariş] --> F[Sevkiyat] --> G[Müşteri faturası] --> H[Tahsilat]
    end
    subgraph MAG["Mağaza"]
        I[İkmal önerisi] --> T[Transfer] --> K[Kasa satışı] --> L[Kasa kapanışı]
    end
    B --> S[(Stok)]
    S --> F
    S --> T
    Y[Sayım] --> S
    B & C & D & F & G & H & K & L & Y --> M[(Muhasebe)]
```

## Temel kurallar

1. **Stok elle değiştirilmez.** Stok, giriş ve çıkış hareketlerinin toplamıdır.
2. **Kesinleşen belge değiştirilmez ve silinmez.** Mal girişi, sevkiyat, fatura, ödeme ve yoldaki transfer ters kayıtla iptal edilir.
3. **Belgeler zincirdir.** Gelmeyen mal faturalanamaz, sevk edilmeyen mal için fatura kesilemez.
4. **Borç her zaman alacağa eşittir.** Dengesiz muhasebe kaydı reddedilir.
5. **Ya hepsi ya hiçbiri.** Muhasebe kaydı oluşmazsa stok hareketi de geri alınır.

## Öne çıkanlar

- **Üçlü eşleştirme:** Satıcı faturası, sipariş fiyatı ve gelen miktarla karşılaştırılır
- **Mal girişi / fatura ara hesabı (GR/IR):** Malı gelmiş, faturası beklenen tutar izlenir
- **Hareketli ortalama maliyet** ve brüt kâr hesabı
- **Beden/renk varyantı** düzeyinde stok takibi
- **Çoklu depo ve iki adımlı transfer:** Yoldaki mal ayrı izlenir, şirketin toplam stoğu değişmez
- **Kör sayım:** Sayan kişi sayım ekranında sistem miktarını görmez, farkı başka biri onaylar
- **Mağaza kasası:** Fiş, stok çıkışı, gelir ve maliyet tek işlemde yazılır, gün sonunda kasa farkı bulunur
- **Mağaza iadesi ve dört göz kuralı:** Kasiyer iadeyi ister, başka bir yetkili onaylar. Fişten kısmi iade alınabilir, mal çıktığı maliyetle stoğa, para ödendiği yoldan müşteriye döner
- **İkmal önerisi:** Son 4 haftanın ağırlıklı satış ortalamasından mağaza ihtiyacını hesaplar, merkezdeki mal yetmezse oranlı paylaştırır
- **Kısmi** teslimat, sevkiyat, faturalama ve ödeme
- **Görevler ayrılığı:** Siparişi açan, malı alan, faturayı giren ve parayı ödeyen farklı rollerdir
- **İşlem geçmişi:** Kimin, ne zaman, hangi belgeyi oluşturduğu ve giriş denemeleri kaydedilir, kayıtlar uygulama üzerinden değiştirilemez
- **Eşzamanlılık:** Stok, fatura ve belge numaraları satır kilidiyle korunur

## Otomatik muhasebe kayıtları

| İşlem | Borç | Alacak |
|---|---|---|
| Mal girişi | 153 Ticari Mallar | 329.01 Ara hesap (GR/IR) |
| Satıcı faturası | 329.01 Ara hesap, 191 İndirilecek KDV | 320 Satıcılar |
| Satıcıya ödeme | 320 Satıcılar | 102 Bankalar |
| Sevkiyat | 621 Satılan Ticari Mallar Maliyeti | 153 Ticari Mallar |
| Müşteri faturası | 120 Alıcılar | 600 Yurt İçi Satışlar, 391 Hesaplanan KDV |
| Tahsilat | 102 Bankalar | 120 Alıcılar |
| Depolar arası transfer | Kayıt yok | Kayıt yok |
| Sayım noksanı | 197 Sayım ve Tesellüm Noksanları | 153 Ticari Mallar |
| Sayım fazlası | 153 Ticari Mallar | 397 Sayım ve Tesellüm Fazlaları |
| Mağaza satışı (gelir) | 100 Kasa veya 108 Kredi Kartı | 600 Yurt İçi Satışlar, 391 Hesaplanan KDV |
| Mağaza satışı (maliyet) | 621 Satılan Ticari Mallar Maliyeti | 153 Ticari Mallar |
| Mağaza iadesi (gelir) | 610 Satıştan İadeler, 191 İndirilecek KDV | 100 Kasa veya 108 Kredi Kartı |
| Mağaza iadesi (maliyet) | 153 Ticari Mallar | 621 Satılan Ticari Mallar Maliyeti |
| Fatura veya ödeme iptali | İlk kaydın alacağı | İlk kaydın borcu |
| Kasa açığı | 197 Sayım ve Tesellüm Noksanları | 100 Kasa |
| Kasadan bankaya | 102 Bankalar | 100 Kasa |

## SAP karşılıkları

Proje SAP ile bağlantılı değildir. Tablo, kavramların SAP'de nereye denk geldiğini gösterir.

| Bu projede | SAP ECC'deki tablo | SAP'deki işlem |
|---|---|---|
| `materials` | MARA | MM03 |
| `purchase_orders`, `purchase_order_items` | EKKO, EKPO | ME21N |
| `material_documents`, `material_document_items` | MKPF, MSEG | MIGO (101/102), VL02N (601/602) |
| `supplier_invoices`, `supplier_invoice_items` | RBKP, RSEG | MIRO |
| `sales_orders`, `sales_order_items` | VBAK, VBAP | VA01 |
| `customer_invoices`, `customer_invoice_items` | VBRK, VBRP | VF01 |
| `journal_entries`, `journal_lines` | BKPF, BSEG | FB03 |
| `payments` | BKPF, BSEG | F-53, F-28 |
| `warehouses` | T001L | |
| `stock_transfers` | MKPF, MSEG | MIGO (303/305) |
| `stock_counts`, `stock_count_items` | IKPF, ISEG | MI01, MI04, MI07 (701/702) |
| `number_ranges` | NRIV | SNRO |

S/4HANA'da malzeme belgeleri MATDOC, muhasebe kalemleri ACDOCA tablosunda tutulur.

## Ekranlar

| Satış siparişi | Ödemeler |
|---|---|
| ![Satış siparişi](docs/satis.png) | ![Ödemeler](docs/odemeler.png) |

| Mağaza kasası | İkmal önerisi |
|---|---|
| ![Mağaza kasası](docs/kasa.png) | ![İkmal önerisi](docs/ikmal.png) |

**Depo bazında stok**

![Stok](docs/stok.png)

**İade onayı (mağaza müdürü)**

![İade onayı](docs/iade.png)

**İşlem geçmişi**

![İşlem geçmişi](docs/gecmis.png)

**Muhasebe: mizan ve belgeler**

![Muhasebe](docs/muhasebe.png)

## Kurulum

Gerekenler: PHP 8.2+, Composer, MySQL veya MariaDB.

```bash
git clone https://github.com/buse213/mini-erp.git
cd mini-erp
composer install
cp .env.example .env
php artisan key:generate
```

`mini_erp` adında boş bir veritabanı oluştur ve `.env` dosyasını düzenle:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=mini_erp
DB_USERNAME=root
DB_PASSWORD=
```

Tabloları ve örnek veriyi oluştur:

```bash
php artisan migrate --seed
php artisan db:seed --class=PurchaseDemoSeeder
php artisan db:seed --class=SalesHistorySeeder
php artisan serve
```

Uygulama `http://127.0.0.1:8000` adresinde açılır.

### Deneme kullanıcıları

Yalnızca yerel ortamda oluşturulur. Hepsinin şifresi `password`.

| E-posta | Rol | Yetki |
|---|---|---|
| `admin@mini-erp.test` | Yönetici | Hepsi |
| `purchasing@mini-erp.test` | Satınalmacı | Satınalma siparişi |
| `warehouse@mini-erp.test` | Depocu | Mal girişi, sevkiyat, transfer, ikmal, sayım |
| `sales@mini-erp.test` | Satışçı | Satış siparişi |
| `accounting@mini-erp.test` | Muhasebeci | Faturalar, mizan, sayım farkı onayı |
| `treasury@mini-erp.test` | Finansçı | Ödeme, tahsilat |
| `cashier@mini-erp.test` | Kasiyer | Mağaza satışı, iade isteği, kasa kapanışı |
| `manager@mini-erp.test` | Mağaza müdürü | İade onayı |

## Testler

```bash
php artisan test
```

87 test, iş kurallarını ve yetkileri doğrular. Testler bellekte çalışan SQLite kullanır, MySQL verisine dokunmaz.

Mizanı terminalden görmek için: `php artisan erp:mizan`

## Kod yapısı

```text
app/
├── Enums/Role.php        Roller ve yetkiler
├── Http/Controllers/     İsteği alır, servisi çağırır
├── Models/               Tablolar ve hesaplanan değerler
└── Services/             Bütün iş kuralları
```

İş kuralları controller'da değil servislerdedir. Aynı kural ekrandan, testten ve seeder'dan aynı şekilde çalışır.

## Kapsam dışı

- Toptan müşteri ve satıcı iadesi
- Fatura ve ödeme iptalinde ikinci kişi onayı
- Kredi kartı tahsilatının bankaya geçişi
- Mevsimsellik ve stoksuz günlerin tahmine etkisi
- Satınalma fiyat farkı toleransı
- Dönem kapanışı ve KDV mahsubu
- Çoklu para birimi
- e-Fatura entegrasyonu
- Kullanıcı ve malzeme yönetimi ekranları

## Teknolojiler

PHP, Laravel 12, MySQL, Blade, PHPUnit
