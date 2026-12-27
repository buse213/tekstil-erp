# Tekstil ERP

Merkez deposu ve mağazaları olan bir tekstil firmasının **satınalma, üretim emri, stok, satış, mağaza, muhasebe ve ödeme** süreçlerini uçtan uca yöneten bir ERP uygulaması. ERP mantığını, özellikle SAP'deki modüllerin birbirine nasıl bağlandığını öğrenmek için Laravel ile geliştirildi.

![Panel](docs/panel.png)

**İçindekiler:** [Temel kurallar](#temel-kurallar) · [Öne çıkanlar](#öne-çıkanlar) · [Roller](#roller) · [Muhasebe kayıtları](#otomatik-muhasebe-kayıtları) · [SAP karşılıkları](#sap-karşılıkları) · [Ekranlar](#ekranlar) · [Kurulum](#kurulum) · [CRM bağlantısı](#crm-bağlantısı) · [MES bağlantısı](#mes-bağlantısı) · [Hemen dene](#hemen-dene) · [Kapsam dışı](#kapsam-dışı)

## Neyi çözüyor?

Depocu mal girişi yaptığında stok artar ve muhasebe kaydı kendiliğinden oluşur. Kimse aynı bilgiyi ikinci kez girmez.

```mermaid
flowchart LR
    subgraph P2P["Satınalma"]
        A[Sipariş] --> B[Mal girişi] --> C[Satıcı faturası] --> D[Ödeme]
    end
    subgraph URE["Üretim"]
        U[Üretim emri] --> V[Üretimden giriş]
    end
    subgraph O2C["Satış"]
        E[Sipariş] --> F[Sevkiyat] --> G[Müşteri faturası] --> H[Tahsilat]
    end
    subgraph MAG["Mağaza"]
        I[İkmal önerisi] --> T[Transfer] --> K[Kasa satışı] --> L[Kasa kapanışı]
        K --> R[İade isteği] --> O[Müdür onayı]
    end
    B --> S[(Stok)]
    V --> S
    S --> F
    S --> T
    Y[Sayım] --> S
    O --> S
    B & C & D & V & F & G & H & K & L & O & Y --> M[(Muhasebe)]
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
- **Üretim emri ve MES bağlantısı:** Emir burada açılır, fabrikada üretilir, biten ürün stoğa ve muhasebeye kendiliğinden işlenir
- **Hareketli ortalama maliyet** ve brüt kâr hesabı
- **Beden/renk varyantı** düzeyinde stok takibi
- **Çoklu depo ve iki adımlı transfer:** Yoldaki mal ayrı izlenir, şirketin toplam stoğu değişmez
- **Kör sayım:** Sayan kişi sayım ekranında sistem miktarını görmez, farkı başka biri onaylar
- **Mağaza kasası:** Fiş, stok çıkışı, gelir ve maliyet tek işlemde yazılır, gün sonunda kasa farkı bulunur
- **Mağaza iadesi ve dört göz kuralı:** Kasiyer iadeyi ister, başka bir yetkili onaylar. Fişten kısmi iade alınabilir, mal çıktığı maliyetle stoğa, para ödendiği yoldan müşteriye döner
- **İkmal önerisi:** Son 4 haftanın ağırlıklı satış ortalamasından mağaza ihtiyacını hesaplar, merkezdeki mal yetmezse oranlı paylaştırır
- **Kısmi** teslimat, sevkiyat, faturalama ve ödeme
- **Görevler ayrılığı:** 8 rol, her adımı başka biri devralır
- **İşlem geçmişi:** Kimin, ne zaman, hangi belgeyi oluşturduğu ve giriş denemeleri kaydedilir, kayıtlar uygulama üzerinden değiştirilemez
- **Giriş güvenliği:** Hesap ve adres bazlı deneme sınırı, oturum yenileme
- **Eşzamanlılık:** Stok, fatura ve belge numaraları satır kilidiyle korunur

## Roller

Siparişi açan, malı alan, faturayı giren ve parayı ödeyen farklı kişilerdir. Böylece tek kişi sahte bir alışı baştan sona yürütemez.

| Rol | Yapabildiği | Deneme kullanıcısı |
|---|---|---|
| Satınalmacı | Satınalma siparişi, üretim emri | `purchasing@mini-erp.test` |
| Depocu | Mal girişi, sevkiyat, transfer, ikmal, sayım | `warehouse@mini-erp.test` |
| Satışçı | Satış siparişi | `sales@mini-erp.test` |
| Kasiyer | Mağaza satışı, iade isteği, kasa kapanışı | `cashier@mini-erp.test` |
| Mağaza müdürü | İade onayı | `manager@mini-erp.test` |
| Muhasebeci | Faturalar, mizan, sayım farkı onayı | `accounting@mini-erp.test` |
| Finansçı | Ödeme, tahsilat | `treasury@mini-erp.test` |
| Yönetici | Bütün yetkiler ve işlem geçmişi. Kendi iade isteğini yine de onaylayamaz | `admin@mini-erp.test` |

Deneme kullanıcıları yalnızca yerel ortamda oluşur, hepsinin şifresi `password`. Yetki hem ekranda hem adreste kontrol edilir: düğmesi görünmeyen işlem, adresi elle yazılınca da reddedilir.

## Otomatik muhasebe kayıtları

| İşlem | Borç | Alacak |
|---|---|---|
| Mal girişi | 153 Ticari Mallar | 329.01 Ara hesap (GR/IR) |
| Üretimden giriş | 153 Ticari Mallar | 151 Yarı Mamuller - Üretim |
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
| Kasa açılışı (bozuk para) | 100 Kasa | 102 Bankalar |
| Kasa açığı | 197 Sayım ve Tesellüm Noksanları | 100 Kasa |
| Kasa fazlası | 100 Kasa | 397 Sayım ve Tesellüm Fazlaları |
| Kasadan bankaya | 102 Bankalar | 100 Kasa |

## SAP karşılıkları

Proje SAP ile bağlantılı değildir. Tablo, kavramların SAP'de nereye denk geldiğini gösterir.

| Bu projede | SAP ECC'deki tablo | SAP'deki işlem |
|---|---|---|
| `materials` | MARA | MM03 |
| `purchase_orders`, `purchase_order_items` | EKKO, EKPO | ME21N |
| `production_orders` | AUFK, AFKO | CO01 |
| `material_documents`, `material_document_items` | MKPF, MSEG | MIGO (101/102), VL02N (601/602) |
| `supplier_invoices`, `supplier_invoice_items` | RBKP, RSEG | MIRO, iptali MR8M |
| `sales_orders`, `sales_order_items` | VBAK, VBAP | VA01 |
| `customer_invoices`, `customer_invoice_items` | VBRK, VBRP | VF01, iptali VF11 |
| `journal_entries`, `journal_lines` | BKPF, BSEG | FB03 |
| `payments` | BKPF, BSEG | F-53, F-28 |
| `warehouses` | T001L | |
| `stock_transfers` | MKPF, MSEG | MIGO (303/305) |
| `stock_counts`, `stock_count_items` | IKPF, ISEG | MI01, MI04, MI07 (701/702) |
| `audit_logs` | CDHDR, CDPOS (değişiklik belgeleri) | |
| Roller ve yetkiler | AGR_DEFINE | PFCG |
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

**İade onayı (mağaza müdürünün ekranı)**

![İade onayı](docs/iade.png)

**İşlem geçmişi**

![İşlem geçmişi](docs/gecmis.png)

**Muhasebe: mizan ve belgeler**

![Muhasebe](docs/muhasebe.png)

## Kurulum

Gerekenler: PHP 8.2+, Composer, MySQL veya MariaDB.

```bash
git clone https://github.com/buse213/tekstil-erp.git
cd tekstil-erp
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

Uygulama `http://127.0.0.1:8000` adresinde açılır. Giriş için [Roller](#roller) tablosundaki kullanıcılardan birini kullan.

## CRM bağlantısı

[Tekstil CRM](https://github.com/buse213/tekstil-crm)'de onaylanan teklif, API üzerinden burada satış siparişine dönüşür.

| İstek | Görevi |
|---|---|
| `GET /api/products` | Satılabilir ürünleri SKU ve KDV hariç fiyatla verir |
| `POST /api/sales-orders` | Tekliften satış siparişi açar. Aynı teklif ikinci sipariş açmaz |

`.env` dosyasındaki `CRM_API_TOKEN`, CRM'deki `ERP_TOKEN` ile aynı olmalıdır. Boşsa API kapalıdır. İki uygulama birlikte çalışırken ERP'yi `php artisan serve --port=8001` ile başlat.

## MES bağlantısı

Burada açılan üretim emrini [Smart Garment MES](https://github.com/buse213/smart-garment-mes) alır, üretim bitince sonucu geri bildirir. Biten ürün stoğa ve muhasebeye işlenir.

| İstek | Görevi |
|---|---|
| `GET /api/production-orders` | Açık üretim emirlerini verir |
| `POST /api/production-orders/{numara}/complete` | Biten miktarı stoğa alır. Aynı bildirim stoğu ikinci kez artırmaz |

`.env` dosyasındaki `MES_API_TOKEN` boşsa API kapalıdır. MES ile birlikte çalışırken de ERP'yi `php artisan serve --port=8001` ile başlat.

## Hemen dene

Rollerin farkını en iyi gösteren senaryo. Bir kullanıcıyı normal pencerede, diğerini gizli pencerede aç:

1. **Kasiyer** kasayı 500 ₺ ile açar, 1 tişörtü nakit satar
2. Aynı fiş için **İade al** der ve sebebini yazar. Stok ve kasa henüz değişmez
3. Kasayı kapatmayı dener, bekleyen iade olduğu için kapanmaz
4. **Mağaza müdürü** isteği onaylar. Mal stoğa girer, para geri verilir
5. **Yönetici** işlem geçmişinde iki kişinin adımlarını görür

## Testler

```bash
php artisan test
```

100 test, iş kurallarını ve yetkileri doğrular. Testler bellekte çalışan SQLite kullanır, MySQL verisine dokunmaz.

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
- Üretimde hammadde tüketimi ve gerçek maliyet (151 hesabı bu yüzden kapanmaz)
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
