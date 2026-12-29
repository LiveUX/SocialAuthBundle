# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v3

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** `composer.json`, `config/services.php`, `src/SocialAuthBundle.php`, `src/Controller/SocialAuthController.php` ve mevcut v1/v2 raporları
- **Kısıt:** Bu taramada bundle kaynak kodu, konfigürasyon ve testler değiştirilmedi. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1 ve v2'de bulunan maddeler tekrar edilmedi. Bu rapor yalnızca yeni dependency/container wiring bulgularını içerir.

## Yönetici özeti

Paket metadata'sı ile gerçek Symfony container gereksinimleri arasında üç yeni uyumsuzluk tespit edildi. `symfony/http-client` ve `symfony/rate-limiter` Composer'da zorunlu runtime bağımlılığı olarak tanımlı değilken servis wiring'i bunlara fiilen bağlanıyor. Ayrıca `symfony/twig-bundle`, kod tarafından opsiyonel davranılmasına rağmen zorunlu bağımlılık olarak tanımlanmış.

İlk iki konu, minimal bir production kurulumu container derleme/servis yükleme aşamasında başarısız olabileceği için işlevsel kullanılabilirlik ve dağıtım riski taşır. Üçüncü konu gereksiz dependency yükü ve uyumluluk kısıtıdır.

## Yeni bulgular

### Yüksek öncelik

#### V3-01 — `symfony/http-client` fiilen zorunlu ancak yalnızca `suggest` olarak tanımlı

**Kanıt:**

- `composer.json` yalnızca `symfony/http-client-contracts` paketini runtime dependency olarak içeriyor.
- `symfony/http-client` yalnızca `suggest` altında yer alıyor.
- `config/services.php` içindeki beş built-in provider, `HttpClientInterface::class` servisine bağlanıyor.
- `AbstractOAuthProvider` constructor'ı `HttpClientInterface` istiyor.
- Provider servisleri, provider'lar disabled olsa bile container'a koşulsuz kaydediliyor.

Contracts paketi interface'i sağlar; gerçek `HttpClientInterface` service implementation'ını sağlamaz. Uygulama Composer metadata'sını izleyerek `symfony/http-client` olmadan kurulursa container derleme aşamasında servis bulunamaması veya provider servisleri yüklenirken hata oluşması mümkündür. Tüm provider'ların disabled olması bu bağımlılığı ortadan kaldırmıyor.

**Etki:** Minimal production kurulumunda deploy/container compilation failure; OAuth özelliği kullanılmasa bile bundle'ın yüklenememesi.

**Öneri:** `symfony/http-client` paketini runtime `require` içine taşıyın veya provider servis registration'ını gerçek anlamda koşullu hale getirip uygulamanın kendi `HttpClientInterface` implementation'ını açıkça destekleyen bir tasarım kurun. Bu karar dokümante edilmelidir; yalnızca contracts paketinin yeterli olduğu izlenimi verilmemelidir.

### Orta öncelik

#### V3-02 — `symfony/rate-limiter` opsiyonel gösteriliyor ancak controller concrete class'a bağlı

**Kanıt:**

- `symfony/rate-limiter` yalnızca `require-dev` ve `suggest` altında bulunuyor.
- `SocialAuthController` constructor'ı doğrudan `?RateLimiterFactory` type-hint kullanıyor.
- `SocialAuthController` servisi her durumda `config/services.php` içinde kaydediliyor.
- `SocialAuthBundle::loadExtension()` içindeki `class_exists()` kontrolü yalnızca config'te `rate_limiter` verilmişse çalışıyor.

Rate limiter yapılandırılmadığında bile controller sınıfı ve service definition container'a dahil ediliyor. Runtime paketi kurulu olmayan bir uygulamada Symfony reflection/container işlemlerinin concrete `RateLimiterFactory` type dependency'sini çözmeye çalışması install/compile failure oluşturabilir. `require-dev` bu problemi test kurulumunda maskeleyebilir.

**Etki:** Rate limiting kullanılmayan uygulamalarda dahi container kurulumu veya servis yüklenmesi başarısız olabilir.

**Öneri seçenekleri:**

1. Rate limiting özelliği bundle'ın zorunlu parçasıysa `symfony/rate-limiter` paketini runtime `require` içine alın.
2. Gerçekten opsiyonel olacaksa controller'dan concrete `RateLimiterFactory` bağımlılığını çıkarın; conditional service registration/decorator veya her zaman mevcut bir abstraction kullanın. Opsiyonel paket yokken sınıf yüklenebilir olmalıdır.
3. Rate limiter yokken `rate_limiter` config'i verilirse erken ve açık bir configuration error üretin; verilmemişse minimal container mutlaka derlenebilmelidir.

### Düşük öncelik / performans ve paketleme

#### V3-03 — `symfony/twig-bundle` zorunlu dependency olarak gereksiz yük oluşturuyor

**Kanıt:**

- `composer.json` `symfony/twig-bundle` paketini runtime `require` içinde zorunlu tutuyor.
- Production source kodunda Twig rendering service'i, `Environment` veya Twig runtime kullanımı yok.
- `SocialAuthBundle::prependExtension()` Twig extension'ı yoksa güvenli biçimde return ediyor.
- Twig'e ait tek içerik, host uygulamanın isteğe bağlı kullanabileceği `_buttons.html.twig` template'i.

Kodun mevcut davranışı Twig'i opsiyonel tasarladığını gösterirken Composer metadata'sı Twig'i zorunlu yapıyor. Bu, Twig kullanmayan uygulamalara gereksiz dependency resolution, paket boyutu, güncelleme yüzeyi ve version conflict maliyeti ekliyor.

**Etki:** Güvenlik açığı değil; install footprint, dependency çözümleme süresi ve framework uyumluluğu açısından gereksiz kısıt.

**Öneri:** Twig entegrasyonu gerçekten opsiyonelse `symfony/twig-bundle` paketini `suggest` bölümüne taşıyın ve template kullanımını README'de opsiyonel olarak açıklayın. Twig zorunlu kabul edilecekse `prependExtension()` içindeki opsiyonel davranış ile dokümantasyon/packaging tercihi tutarlı hale getirilmelidir.

## Tekrar edilmeyen önceki rapor maddeleri

Aşağıdaki v1/v2 maddeleri bu raporda tekrarlanmadı:

- OIDC/JWT imza ve süre doğrulaması
- Callback origin / trusted proxy riski
- Hesap bağlama ve e-posta güven politikası
- PKCE kapsamı ve OIDC claim tutarlılığı
- Facebook token query-string hassasiyeti
- Passwordless rate-limit, replay, cache atomikliği ve input sınırları
- Dynamic provider config davranışı
- Duplicate provider name
- `rawClaims` veri minimizasyonu
- Scope allowlist'i
- Test/CI, genel performans, metadata açıklaması ve redirect uyumluluğu

## Doğrulama durumu

- Bu rapor üretimi sırasında bundle dosyalarında değişiklik yapılmadı.
- Önceki yerel doğrulama sonuçları: PHPUnit `10 test / 41 assertion` başarılı; PHP lint `22 dosya` başarılı; `composer validate` başarılı; `composer audit` advisory bulmadı.
- Bu raporun odak noktası dependency/container metadata incelemesidir. Runtime dependency'siz minimal Symfony uygulamasıyla ayrı bir container compilation testi henüz yapılmadı.

## Öncelikli aksiyon sırası

1. `symfony/http-client` bağımlılığının zorunlu mu yoksa gerçek anlamda injectable/opsiyonel mi olduğuna karar verin ve Composer/container tasarımını eşitleyin.
2. `symfony/rate-limiter` için zorunlu dependency veya yüklenebilir abstraction/conditional service tasarımından birini seçin.
3. Twig entegrasyonunu opsiyonel paketleme ile hizalayın.
4. Bu üç karar için Twig'siz, rate-limiter'sız ve http-client'siz minimal container derleme testlerini CI'a ekleyin.
