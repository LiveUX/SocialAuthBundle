# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v2

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut çalışma ağacındaki `src/`, `config/`, `templates/`, `tests/`, `composer.json`, `README.md` ve önceki `docs/security-audit-v1.md`
- **Kısıt:** Bu taramada bundle kaynak kodunda, konfigürasyonda veya testlerde değişiklik yapılmadı. Yalnızca bu yeni rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1'de zaten raporlanan konular tekrarlanmadı. OIDC/JWT imza-süre doğrulaması, canonical callback origin, hesap bağlama politikası, genel Passwordless abuse/rate-limit, scope politikası, temel test eksikleri, dokümantasyon uyumsuzluğu ve genel performans önerileri bu raporda yeniden bulgu olarak yazılmadı.
- **Durum:** Statik kod incelemesi ve yerel kontrollerdir; canlı OAuth sağlayıcı testi, üretim trafiği analizi ve penetrasyon testi değildir.

## Yönetici özeti

v1 sonrası mevcut kodda yeni ve ayrı değerlendirilen başlıca riskler şunlardır: Facebook veri silme imzasının süresiz yeniden oynatılabilmesi, passwordless deneme sayacının cache yazma hatasında sessizce korunamaması, passwordless girdilerinin boyut/tip sınırlarının olmaması, dinamik provider config'in aynı akışta tutarsızlaşabilmesi, provider adı çakışmalarının sessiz override oluşturması ve profile içindeki ham sağlayıcı verisinin kontrolsüz veri/memory yüzeyi.

Bunlar bu turda **uygulanmadı**; kullanıcı talebi gereği bundle'a herhangi bir değişiklik yapılmadı.

## Yeni bulgular

### Yüksek öncelik

#### V2-01 — Facebook data-deletion `signed_request` replay koruması yok

**Dosya:** `src/Controller/SocialAuthController.php:64-90`, `src/Provider/FacebookProvider.php:103-133`

İmza HMAC ile doğrulanıyor ancak payload içindeki `issued_at`/zaman bilgisi kontrol edilmiyor ve aynı imzalı istek için nonce/idempotency kaydı tutulmuyor. Geçerli bir `signed_request`, ele geçirilmesi veya log/ara katmanda tekrar gönderilmesi halinde süresiz yeniden gönderilebilir. Sonuç, host uygulamanın `handleDataDeletion()` politikasına göre aynı kullanıcı için tekrar tekrar silme işlemi, audit gürültüsü veya kaynak tüketimi olabilir. İmza sahteciliği değildir; problem geçerli mesajın sınırsız tekrar kullanılabilmesidir.

**Öneri:** Meta'nın güncel payload sözleşmesine göre `issued_at` alanını zorunlu/uygun zaman penceresiyle doğrulayın; saat toleransını yapılandırılabilir tutun. Sağlayıcı imzalı benzersiz request id varsa kısa TTL'li idempotency cache ile tekilleştirin. Host silme işlemini zaten idempotent tasarlamalı ve tekrar çağrıları düşük maliyetle ele almalıdır. Payload alanlarının yokluğu halinde güvenli şekilde reddedin.

### Orta öncelik

#### V2-02 — OTP başarısız deneme sayacı cache yazma hatasında sessizce kaybolabiliyor

**Dosya:** `src/Service/PasswordlessService.php:111-118`

Yanlış OTP sonrasında `save($item)` dönüş değeri kontrol edilmiyor. Cache backend geçici olarak yazamıyorsa veya dağıtık backend'de yazma başarısız oluyorsa yöntem yine `false` dönüyor fakat `attempts` artışı kalıcılaşmıyor. Saldırgan aynı challenge üzerinde sınırsız yanlış deneme yapabilir; doğru OTP'nin 6 haneli alanı için teorik brute-force maliyeti düşer. Bu durum v1'deki genel atomiklik/abuse bulgusundan farklı olarak doğrudan hata dönüşünün kontrol edilmemesidir.

**Öneri:** Deneme sayacı yazılamadığında doğrulamayı güvenli başarısızlıkla sonlandırın ve operasyonel hata metriği üretin; cache backend'in atomik increment/compare-and-set yeteneği olan bir adaptörünü tercih edin. `save()` başarısızlığında challenge'ı silmek, lockout yönünde fail-closed seçeneklerden biridir. Cache hatasını kullanıcıya ayrıntılı biçimde göstermeyin.

#### V2-03 — Passwordless challenge için boş veya sınırsız uzunlukta girdiler kabul ediliyor

**Dosya:** `src/Service/PasswordlessService.php:26-30, 68-72, 160-168`

`channel` ve `identifier` yalnızca trim/lowercase ediliyor. Boş channel/identifier ile challenge oluşturulabiliyor; uzunluk ve karakter/format sınırı yok. Çok uzun Unicode girdiler hash öncesi CPU/memory tüketimini artırabilir ve endpoint host uygulama tarafından açıldığında cache'e anlamsız challenge yazılmasına, abuse ve gözlemlenebilirlik sorunlarına yol açabilir. `verifyOtp()` de channel/identifier için aynı doğrulama eksikliğini taşıyor.

**Öneri:** Desteklenen channel değerlerini allowlist (`email`, `sms` gibi) ile sınırlandırın; identifier için channel bazlı format, normalize edilmiş maksimum uzunluk ve boşluk kontrolü uygulayın. Ham identifier'ı cache key'e koymak yerine mevcut hash yaklaşımını koruyun. Challenge üretimini çağıran katmanda IP/identifier limitine ek olarak servis seviyesinde de güvenli sınırlar uygulayın.

#### V2-04 — Dinamik provider config aynı OAuth akışında değişebilir veya pahalı olabilir

**Dosya:** `src/Service/SocialAuthManager.php:64-112, 115-120, 173-192`; `src/Contract/ProviderConfigProviderInterface.php:13-16`

`resolveConfig()` her çağrıda `ProviderConfigProviderInterface::getProviderConfig()` çalıştırıyor. Start isteği ile callback isteği arasında config provider'daki client id/secret, enabled veya scope değişirse authorization URL bir credential ile üretilip callback başka credential ile exchange edilebilir; bu beklenen rotasyon anında geçerli akışların topluca başarısız olmasına yol açar. Ayrıca `getEnabledProviders()` içinde provider başına dinamik veri kaynağı sorgusu yapılabilir; sayfa render performansı ve DB yükü config provider'ın cache davranışına bağlıdır.

**Öneri:** Config provider'ın rotasyon/snapshot sözleşmesini açıkça tanımlayın. En azından kısa TTL'li güvenli config cache, tek request içi memoization ve credential rotasyonunda eski credential overlap/grace period kullanın. Secret'ları session'a koymadan akışın hangi config sürümüyle başlatıldığını state kaydına bağlamak veya callback'te kontrollü sürüm doğrulamak değerlendirilebilir. Secret, config cache logları ve profiler çıktılarında redakte edilmelidir.

#### V2-05 — Aynı provider adıyla birden fazla tagged provider sessizce override ediliyor

**Dosya:** `src/Service/SocialAuthManager.php:37-40`

Constructor provider iterable'ını `$this->providers[$name] = $provider` ile map'liyor. Dahili provider ile aynı `getName()` döndüren custom provider veya iki custom provider varsa son servis sessizce öncekinin yerine geçer. Konfigürasyon, güvenlik kontrolü ve gerçek endpoint davranışı beklenmeyen implementasyona kayabilir; container tag sırası bunun fark edilmesini zorlaştırır.

**Öneri:** Duplicate provider adını container compile aşamasında hata yapacak şekilde doğrulayın veya constructor'da açık `LogicException` üretin. Provider adlarını küçük harf/izin verilen karakterlerle normalize edip unique sözleşmesini interface dokümantasyonuna ekleyin. Testte duplicate registration senaryosu bulunmalıdır.

#### V2-06 — `rawClaims` profilin veri/memory ve log sızıntısı yüzeyini büyütüyor

**Dosya:** `src/Model/SocialUserProfile.php:9-21`; provider'lar `rawClaims` oluşturucuları

Profile, provider'ın döndürdüğü tüm userinfo/claim dizisini public ve immutable property olarak taşıyor. Bu alan provider'a göre ek kişisel veri, tenant/organizasyon bilgisi veya beklenmeyen büyük nested veri içerebilir. Host handler profile'ı loglarsa, serialize ederse veya session/queue içine koyarsa gereksiz veri saklama ve memory/PII yayılımı oluşur. Bu, provider endpoint'ine SSRF değildir; veri minimizasyonu ve operasyonel sızıntı riskidir.

**Öneri:** Varsayılan public profile'dan `rawClaims` alanını kaldırmayı veya opt-in bir `include_raw_claims` ayarı yapmayı değerlendirin. En azından provider başına allowlist ile gerekli claim'leri kopyalayın, boyut/nesting sınırı koyun ve dokümantasyonda loglanmaması gerektiğini açıkça belirtin. `toArray()` zaten rawClaims döndürmediği için mevcut serialization yüzeyinin sessiz ve ayrı davranışını test edin.

### Düşük öncelik / bakım

#### V2-07 — Paket metadata'sı gerçek provider kapsamını hâlâ yanlış anlatıyor

**Dosya:** `composer.json:3,16-22`

README v1 çalışmasında güncellense de Composer description hâlâ yalnızca Google, Facebook ve LinkedIn'i listeliyor; keywords içinde Microsoft/Apple yok. Paket arama sonuçları, otomatik katalog bilgisi ve kullanıcı beklentisi kodla uyuşmuyor. Güvenlik açığı değildir ancak bakım/tedarik zinciri görünürlüğünü düşürür.

**Öneri:** Description ve keywords'i gerçek beş provider kapsamıyla eşitleyin; paket sürümü/CHANGELOG ile rapor sürümünü ayırın. Bu tarama talebi gereği değişiklik yapılmadı.

#### V2-08 — HTTP redirect kapatma değişikliğinin provider uyumluluk testi yok

**Dosya:** mevcut çalışma ağacında `src/Provider/AbstractOAuthProvider.php:49-54, 80-85`

HTTP isteklerine `max_redirects => 0` eklenmiş. Bu güvenlik açısından olumlu bir SSRF/credential-forwarding savunmasıdır; ancak provider endpoint'lerinin redirect ile yeni canonical host'a yönlendirilmesi halinde canlı auth akışı beklenmedik biçimde kırılabilir. Mevcut testler MockHttpClient ile redirect davranışını kapsamıyor. Bu bulgu bir güvenlik açığı değil, uygulanan sertleştirmenin geriye dönük uyumluluk riskidir.

**Öneri:** Her provider token/userinfo endpoint'i için redirect beklenmediğini resmi dokümana göre staging'de doğrulayın. Gerekirse yalnız allowlist edilmiş HTTPS host'lara tek redirect izni veren bir transport/policy tasarlayın; global redirect açmayın. Redirect sırasında Authorization header ve secret taşınmadığını test edin.

## Tekrar edilmeyen v1 konuları

Aşağıdaki maddeler v1'de mevcut ve bu raporda yeniden bulgu olarak açılmadı:

- ID token JWT imza/`exp`/`iat` doğrulaması
- Canonical callback origin ve trusted proxy/Host yapılandırması
- Hesap bağlama ve doğrulanmış e-posta politikası
- Provider'lar arası PKCE kapsamı
- OIDC id-token/userinfo tutarlılığı
- Facebook token query-string hassasiyeti
- Genel Passwordless rate-limit, enumeration, atomiklik ve gönderim sınırları
- Scope allowlist'i
- Genel test kapsamı, CI/static analysis ve dokümantasyon eksikleri
- Genel profil akışı performansı ve telemetri ihtiyacı

## Yerel doğrulamalar

- `vendor/bin/phpunit tests/Unit/SocialAuthBundleTest.php`: **10 test, 41 assertion başarılı**.
- `php -l`: `src/`, `config/`, `tests/` altında **22 PHP dosyası başarılı**.
- `composer validate --no-check-publish`: **başarılı**.
- `composer audit --no-interaction`: **bilinen advisory bulunmadı**.
- Bu turda **bundle dosyaları değiştirilmedi**; yalnızca `docs/security-audit-v2.md` oluşturuldu.
- Bu rapor statik/yerel incelemedir; canlı provider entegrasyonu, gerçek proxy/Host konfigürasyonu, dağıtık cache yarış testi, load test ve pentest yapılmadı.

## Öncelikli aksiyon sırası

1. `signed_request` freshness + replay/idempotency politikasını netleştirin.
2. OTP attempt counter yazma hatasını fail-closed ele alın ve atomik cache stratejisini belirleyin.
3. Passwordless input allowlist/format/length sınırlarını koyun.
4. Dynamic config için cache/snapshot/credential rotation sözleşmesi belirleyin.
5. Duplicate provider registration'ı fail-fast yapın.
6. `rawClaims` veri minimizasyonu ve log/serialization politikasını netleştirin.
7. `max_redirects => 0` için provider uyumluluk testleri ve metadata düzeltmesini planlayın.
