# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v5

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut çalışma ağacındaki tüm bundle kaynakları, konfigürasyon, testler, Composer metadata'sı ve `docs/security-audit-v1.md`–`v4.md`
- **Kısıt:** Kullanıcı talebi gereği bundle'da hiçbir değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1-v4 raporlarında bulunan bulgular tekrarlanmadı. Aşağıdaki maddeler yalnızca yeni veya önceki maddelerden bağımsız ayrıntılardır.
- **Not:** Çalışma ağacında önceki turdan kalma değişiklikler mevcuttur; bu taramada değiştirilmemiştir.

## Yönetici özeti

Bu turda yeni tespit edilen konular, provider profile doğrulamasının tutarlılığı, veri doğrulama sınırları, paket/container davranışı ve kaynak tüketimi etrafındadır. En önemli yeni risk, LinkedIn/Microsoft akışlarında nonce beklenmesine rağmen token yanıtında ID token yoksa nonce doğrulamasının atlanabilmesidir. Ayrıca passwordless servisinin `cache.app` runtime bağımlılığı metadata'da eksik, provider yanıt gövdeleri boyutlandırılmamış, `SocialUserProfile` deserialization güvenliği v4'teki strict `email_verified` bulgusunun ötesinde kimlik alanlarında gevşek, Facebook silme callback'inde `user_id` biçim kontrolü yok, callback route'unda geçerli ama kayıtlı olmayan provider'lar için erken route-level rejection yok; ve yapılandırılmış ama kullanılmayan paket/API yüzeyleri bulunmaktadır.

## Yeni bulgular

### Yüksek öncelik

#### V5-00 — `cache.app` passwordless servisinin zorunlu runtime bağımlılığı metadata'da eksik

**Dosyalar:** `composer.json:24-48`, `config/services.php:59-64`, `src/SocialAuthBundle.php:80-84`

`PasswordlessService` her durumda container'a kaydediliyor ve varsayılan olarak `cache.app` servisine bağlanıyor. Ancak `symfony/cache` yalnızca `require-dev` altında bulunuyor; `psr/cache` interface sağlar fakat Symfony'nin `cache.app` servis tanımını sağlamaz. Passwordless özelliği hiç kullanılmasa bile, yalnızca production `require` bağımlılıklarıyla kurulum yapan uygulamada container derleme/servis çözümleme başarısız olabilir.

**Öneri:** `symfony/cache` paketini runtime `require` içine alın veya passwordless servis kaydını gerçekten koşullu yapın. İkinci seçenekte açıkça yapılandırılmış bir `CacheItemPoolInterface`/cache service'i yalnızca passwordless etkinleştirildiğinde zorunlu kılınmalıdır. Dev bağımlılıkları olmadan minimal container compilation testi eklenmelidir.

#### V5-00b — Provider yanıt gövdeleri boyut sınırı olmadan tamamen decode ediliyor

**Dosya:** `src/Provider/AbstractOAuthProvider.php:57-58, 87-88`

Token ve user-profile yanıtları `toArray(false)` ile tamamen memory'ye alınarak JSON decode ediliyor. HTTP response body için maksimum boyut sınırı yok; `Content-Length` kontrolü veya chunked response için bounded buffering uygulanmıyor. Sabit provider URL'leri doğrudan SSRF riskini azaltır, ancak provider endpoint'i, proxy veya upstream bozulması/kompromisi durumunda beklenmeyen büyük yanıt PHP worker'ının memory/CPU kaynaklarını tüketebilir.

**Etki:** Login callback sırasında memory exhaustion, worker saturation ve denial of service.

**Öneri:** Token ve profile yanıtları için ayrı, konservatif maksimum byte limitleri belirleyin; `Content-Length` üst sınırını decode'dan önce reddedin ve chunked yanıtları sınırlı buffer/stream ile okuyun. Symfony HttpClient seçeneklerinin response size davranışını doğrulayın ve oversized response testleri ekleyin.

### Orta öncelik

#### V5-01 — LinkedIn ve Microsoft nonce doğrulaması ID token yoksa tamamen atlanıyor

**Dosyalar:** `src/Provider/LinkedInProvider.php:67-73`, `src/Provider/MicrosoftProvider.php:81-91`, `src/Service/SocialAuthManager.php:206-215`

Her iki provider için `supportsNonce()` `true` ve manager session'a `expectedNonce` koyuyor. Ancak provider kodu yalnızca token yanıtında `id_token` string olup decode sonucu boş değilse claim doğrulaması yapıyor:

```php
$idTokenClaims = is_string($tokenData['id_token'] ?? null)
    ? $this->decodeIdTokenClaims($tokenData['id_token'])
    : [];

if ($idTokenClaims !== []) {
    $this->verifyOidcNonce($expectedNonce, $idTokenClaims);
}
```

ID token yoksa, malformed ise veya payload decode edilemezse nonce kontrolü gerçekleşmiyor; akış yalnızca userinfo `sub` ile devam ediyor. Bu, nonce-supported olarak işaretlenen provider'ın authorization response ile token/userinfo kimliğini bağlama garantisini bozar. V1'deki genel OIDC doğrulama eksikliği ve v2'deki claim tutarlılığı bulgusunun aksine, bu nokta belirli ve doğrudan gözlenen bir **gerekli nonce kontrolünün koşullu bypass edilmesi** kusurudur.

**Öneri:** `supportsNonce() === true` olan provider'da `expectedNonce` mevcutsa geçerli bir ID token ve nonce zorunlu kılınmalı; token yok/malformed/nonce yoksa callback reddedilmeli. Ayrıca ID token `sub` ile userinfo `sub` eşleşmesi zorunlu olmalı. Sağlayıcı gerçekten nonce'ı ID token'da dönmüyorsa `supportsNonce()` davranışı ve akış protokolü yeniden tasarlanmalı; güvenlik kontrolü sessizce atlanmamalıdır.

### Orta öncelik

#### V5-02 — `SocialUserProfile::fromArray()` kimlik alanlarında boş/geçersiz değerleri kabul ediyor

**Dosya:** `src/Model/SocialUserProfile.php:50-60`

V4'te raporlanan `email_verified` strict cast probleminden ayrı olarak `fromArray()` şu alanları körlemesine string'e çeviriyor:

```php
provider: (string) ($data['provider'] ?? ''),
providerUserId: (string) ($data['provider_user_id'] ?? ''),
```

Eksik/null değerler `''` olur; whitespace, kontrol karakterleri, beklenmeyen provider adları ve aşırı uzun kimlikler de kabul edilir. Bu modelin kendisi kimlik doğrulama yapmıyor olsa da cache/queue/request/persistence sınırından yeniden oluşturulan profil host handler'a boş veya yanlış provider kimliği sunabilir. Host tarafında `(provider, providerUserId)` eşleştirme, authorization veya audit mantığı varsa yanlış kayıt, veri tutarsızlığı veya log injection riski doğabilir.

**Öneri:** `fromArray()` için zorunlu, non-empty ve normalize edilmiş `provider`/`providerUserId` doğrulaması uygulayın; provider allowlist veya en azından güvenli identifier karakter/uzunluk politikası belirleyin. Geçersiz input'ta sessizce boş profile üretmek yerine exception veya `null`/Result sözleşmesi kullanın. `firstName`, `lastName`, `displayName`, `avatarUrl` için de maksimum uzunluk ve gerektiğinde URL scheme politikası düşünülmelidir.

#### V5-03 — Facebook data deletion `user_id` yalnızca string/non-empty kontrolünden geçiyor

**Dosya:** `src/Controller/SocialAuthController.php:81-87`

Callback'ten gelen signed payload için `user_id` sadece string ve boş değil olarak kontrol ediliyor. İmza doğrulaması payload'ın Meta tarafından imzalandığını gösterir; ancak uygulama handler'ı numeric Facebook ID bekliyorsa `0`, whitespace, çok uzun string, Unicode kontrol karakterleri veya biçim dışı değerler handler'a iletilebilir. Host uygulama bu değeri SQL, audit veya dış servislere doğrudan taşıyorsa doğrulama/normalizasyon yükü artar.

**Öneri:** Meta'nın resmi `user_id` biçimine göre strict format ve maksimum uzunluk doğrulaması yapın; `trim` sonrası non-empty numeric string gibi gerçek sözleşmeye uygun policy belirleyin. Handler'a geçmeden önce kanonikleştirin. Silme endpoint'inde input reddetme ve handler idempotency davranışını test edin. Bu, v2'deki signed-request replay bulgusundan ayrıdır; burada konu imzalı payload içindeki alanın tip/format sınırıdır.

#### V5-04 — Geçerli route provider allowlist'i ile gerçek provider kaydı arasında erken uyuşmazlık kontrolü yok

**Dosyalar:** `config/routes.php:9-17`, `src/Service/SocialAuthManager.php:84-90, 115-120`

Route requirement `provider => '[a-z0-9_-]+'` birçok key'i kabul eder; manager ancak controller çağrıldıktan sonra provider map'inde arama yapar. Bilinmeyen provider'lar için erken route-level 404 veya enum allowlist yoktur. Bu tek başına auth bypass değildir; ancak callback/start endpoint'i yüksek hacimli taramalarda gereksiz Symfony/controller/session/rate-limit işlemi üretir ve custom provider name sözleşmesiyle route sözleşmesini ayırır.

**Öneri:** Built-in provider'lar için route requirement'ı açık allowlist ile daraltın veya controller girişinde provider adı için constant-time olmayan ama açık bir allowlist/erken 404 politikası kullanın. Extensible custom provider desteği korunacaksa route regex + manager lookup bilinçli tasarım olarak dokümante edilmeli ve unknown-provider istekleri düşük maliyetli biçimde sonlandırılmalıdır. Rate limiter anahtarına unknown provider değerlerinin sınırsız çeşitliliğini sokmamaya dikkat edin.

### Düşük öncelik / bakım ve performans

#### V5-05 — `SocialUserProfile::toArray()` ile `rawClaims` arasında veri kaybı/sözleşme belirsizliği var

**Dosyalar:** `src/Model/SocialUserProfile.php:21, 33-45, 50-61`

Model public `rawClaims` taşımasına rağmen `toArray()` bunu dışarıda bırakıyor; `fromArray()` de `rawClaims` geri kurmuyor. Profile `toArray()` ile cache/queue/serialization sınırından geçirilirse provider'ın ham claim'leri sessizce kayboluyor. Bu güvenlik açısından veri minimizasyonu olarak olumlu olabilir; fakat aynı modelin round-trip API'si açısından sürprizdir ve host application'ın downstream kararları farklı davranabilir. V2'de raporlanan rawClaims'in fazla veri taşıma riskinden farklı olarak bu bulgu, eksik/örtük serialization sözleşmesidir.

**Öneri:** Public DTO sözleşmesini netleştirin: `rawClaims` bilinçli olarak transient ise property/documentation ile açıkça belirtin ve `toArray()` round-trip testini buna göre yazın; taşınması gerekiyorsa allowlist edilmiş güvenli claim'leri ekleyin. Ham claim'leri taşımak yerine versioned normalized fields tercih edin.

#### V5-06 — HTTP timeout tüm provider'larda sabit global değer; bağlantı/read timeout ayrımı yok

**Dosyalar:** `src/DependencyInjection/Configuration.php:42-45`, `src/SocialAuthBundle.php:73-78`, `src/Provider/AbstractOAuthProvider.php:15-18, 49-54, 79-85`

Tek `http_timeout` değeri connect, response/read ve toplam süre için kullanılıyor; `max_duration` timeout+5 ile türetiliyor. Yavaş bir provider için artırılan değer, diğer provider'larda request worker'larını daha uzun meşgul eder. Dış servis yavaşlamasında eşzamanlı PHP-FPM/worker tüketimi ve tail latency artabilir. Bu v1'deki genel telemetri önerisinden farklı, konfigürasyon modelindeki somut timeout ayrımı eksikliğidir.

**Öneri:** Connect timeout, per-request timeout ve total deadline'i ayrı yapılandırılabilir sınırlar yapın; provider'a göre güvenli üst limit ve jitter/backoff olmadan kontrollü retry politikası belirleyin. OAuth code exchange idempotency/tek kullanım nedeniyle kör retry yapılmamalıdır. Timeout exception'ları metric/log correlation id ile izlenmeli, secret içermemelidir.

#### V5-07 — Graph API version sabit kodlanmış ve lifecycle geçişi için config/uyarı yok

**Dosya:** `src/Provider/FacebookProvider.php:14-17`

Facebook Graph API `v21.0` sabit bir constant olarak kullanılıyor. Sağlayıcı sürümünün sunset/deprecation tarihine gelmesi tüm Facebook login ve data-deletion akışını aynı anda bozabilir; sürüm güncellemesi paket release'ine bağlıdır. Bu doğrudan güvenlik açığı değildir ancak kullanılabilirlik, bakım ve kesintisiz upgrade riskidir.

**Öneri:** Provider sürümünü rastgele kullanıcı input'u olarak kabul etmeden kontrollü package/config seçeneği veya provider release matrisi kullanın. Supported version için CI contract testleri, sunset takvimi ve upgrade notu ekleyin. Data deletion ve OAuth endpoint sürümleri birlikte uyumlu doğrulanmalıdır.

#### V5-08 — `PasswordlessService` public ama controller/contract/delivery entegrasyonu yok

**Dosya:** `src/Service/PasswordlessService.php:14-178`, `config/services.php:59-64`, `src/Contract/` altında passwordless contract yok

Servis container'a kaydediliyor, fakat challenge üretimini rate-limit eden, OTP/magic token gönderen, doğrulama sonucunu oturumla bağlayan veya expiry/abuse policy'sini uygulayan bundle endpoint/contract bulunmuyor. V1/v2 genel passwordless abuse bulgusundan ayrı yeni nokta, API'nin yarım/ambiguous olmasıdır: package consumer `createChallenge()` çağrısını kendi controller'ında yanlış güvenlik varsayımlarıyla expose edebilir ve bundle'ın public capability'si güvenli kullanım sınırlarını type-level olarak belirtmez.

**Öneri:** Passwordless'ı bilinçli olarak experimental/low-level API olarak işaretleyip README'de explicit integration contract, delivery boundary, required rate limiting, CSRF/session binding ve enumeration policy verin; ya da capability'yi ayrı bir bundle/service paketine taşıyın. Kullanılmayan feature gerçekten public support değilse container'a koşulsuz service kaydetmenin dependency/API maliyetini değerlendirin.

## Tekrar edilmeyen önceki rapor konuları

- V1: JWT imza/süre, callback origin, hesap bağlama, PKCE, OIDC consistency, token-exchange URL, genel test/performans.
- V2: Facebook signed-request replay, passwordless input/atomiklik, dynamic config, duplicate provider, rawClaims veri minimizasyonu, redirect uyumluluğu.
- V3: http-client/rate-limiter/Twig dependency wiring.
- V4: Facebook bearer token URL sızıntısı ve `email_verified` strict cast.

## Yerel doğrulama

- Bundle dosyaları bu taramada değiştirilmedi; yalnızca `docs/security-audit-v5.md` oluşturuldu.
- Önceki yerel doğrulamalar: PHPUnit `10 test / 41 assertion`; PHP lint `22 dosya`; `composer validate` başarılı; `composer audit` advisory bulmadı.
- Bu rapor canlı provider API, gerçek proxy/Host, distributed cache, load test veya pentest içermez.

## Öncelikli aksiyon sırası

1. LinkedIn/Microsoft nonce yok/malformed ID token yolunu fail-closed yapın ve `sub` tutarlılığı testi ekleyin.
2. Profile deserialization için kimlik alanı validation sözleşmesini belirleyin; v4 strict boolean düzeltmesiyle birlikte test matrisini genişletin.
3. Facebook deletion `user_id` formatını resmi sözleşmeye göre doğrulayın.
4. Timeout modelini connect/read/deadline olarak ayırın ve provider lifecycle/version yönetimi planlayın.
5. Passwordless API'nin public support seviyesini ve host entegrasyon sözleşmesini açıkça tanımlayın.
