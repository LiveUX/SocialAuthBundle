# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v4

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** `src/`, `config/`, `tests/`, `composer.json`, mevcut v1/v2/v3 raporları
- **Kısıt:** Bu taramada bundle üzerinde hiçbir değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** Önceki raporlarda bulunan maddeler tekrarlanmadı.

## Yönetici özeti

Bu taramada iki yeni bulgu ayrıştırıldı: Facebook Graph API profil çağrısında bearer access token'ın URL query parametresi olarak taşınması ve `SocialUserProfile::fromArray()` içinde strict olmayan boolean dönüşümü. Her iki konu da v1-v3 raporlarında yer almayan, doğrudan mevcut koddan doğrulanabilen yeni bulgulardır.

OTP cache `save()` hatasının sessizce yok sayılması bu rapora eklenmedi; aynı konu v2'deki `V2-02` bulgusunda zaten raporlanmıştır.

## Yeni bulgular

### Orta öncelik

#### V4-01 — Facebook bearer access token profil URL'ine yazılıyor

**Dosya:** `src/Provider/FacebookProvider.php:67-73`

Facebook profil isteğinde access token şu anda query parametresi olarak gönderiliyor:

```php
$profileUrl = $this->buildUrl(self::USERINFO_URL, [
    'fields' => 'id,name,first_name,last_name,email,picture.type(large)',
    'access_token' => $accessToken,
]);
```

Bearer token URL içinde bulunduğu için web server access logları, reverse proxy logları, APM/tracing sistemleri, debug araçları, outbound request kayıtları ve benzeri telemetry katmanlarına taşınabilir. Token'ı ele geçiren kişi, token geçerli olduğu sürece Facebook Graph API çağrıları yapabilir.

Bu bulgu v1'de raporlanan Facebook token-exchange URL'indeki `client_secret` ve authorization `code` riskinden ayrıdır; burada doğrudan API erişim yetkisi veren bearer token sızmaktadır.

**Öneri:** Meta Graph API'nin kullanılan sürümü için `Authorization: Bearer <token>` header desteğini doğrulayın ve token'ı URL'den çıkarın. Header desteği yoksa bütün HTTP/proxy/APM katmanlarında query redaction uygulanmalı, URL loglama kapatılmalı veya token parametresi güvenilir şekilde maskelenmelidir. Ayrıca token değerinin exception, tracing span ve debug dump'larında görünmediği test edilmelidir.

**Doğrulama testi:** Mock HTTP client request'inin URL'inde `access_token` bulunmadığını ve token'ın yalnızca Authorization header'ında bulunduğunu kontrol eden provider testi eklenmelidir.

#### V4-02 — `SocialUserProfile::fromArray()` strict olmayan cast ile sahte verified email üretebilir

**Dosya:** `src/Model/SocialUserProfile.php:50-60`

`email_verified` alanı şu şekilde dönüştürülüyor:

```php
emailVerified: (bool) ($data['email_verified'] ?? false),
```

PHP'de boş olmayan herhangi bir string `true` olur. Bu nedenle `"false"`, `"0"` dışındaki beklenmeyen metinler veya zayıf bir dış sınırdan gelen attacker-controlled değerler doğrulanmış e-posta gibi değerlendirilebilir:

```php
SocialUserProfile::fromArray([
    'email' => 'user@example.com',
    'email_verified' => 'false',
])->hasVerifiedEmail(); // true
```

Profil verisi HTTP request, cache, queue, persistence veya başka bir weakly typed sınırdan yeniden oluşturuluyorsa host uygulama bu sonucu hesap bağlama/onboarding kararında kullanabilir. Provider'larda yapılan strict claim kontrolleri bu modelin `fromArray()` girişindeki dönüşüm riskini ortadan kaldırmaz.

**Öneri:** Boolean alanı yalnızca strict `true` kabul edecek şekilde deserialize edin:

```php
emailVerified: ($data['email_verified'] ?? false) === true,
```

Geriye dönük olarak string serialization desteklenmesi gerekiyorsa yalnızca açık allowlist (`true`, `1`, gerekiyorsa `"true"`, `"1"`) uygulanmalı; rastgele truthy string'ler reddedilmelidir. `fromArray()` için `"false"`, `"0"`, `1`, `"1"`, `true`, `false`, `null` test matrisi eklenmelidir.

## Tekrar edilmeyen önceki bulgular

Bu raporda aşağıdaki önceki konular yeniden yazılmadı:

- OIDC/JWT doğrulama eksikleri ve callback origin riski (v1)
- Hesap bağlama, PKCE, OIDC claim tutarlılığı ve Facebook token-exchange query hassasiyeti (v1)
- Genel Passwordless abuse/atomiklik ve OTP failed-save problemi (`V2-02`) (v1/v2)
- Facebook signed-request replay, passwordless input sınırları, dinamik config, duplicate provider, `rawClaims` (v2)
- Runtime dependency/container wiring ve Twig paketleme (v3)
- Scope, test/CI, genel performans, metadata ve redirect uyumluluğu (v1/v2)

## Yerel doğrulama durumu

- Bu rapor sırasında bundle dosyalarında değişiklik yapılmadı.
- Önceki doğrulamalar: PHPUnit `10 test / 41 assertion` başarılı; PHP lint `22 dosya` başarılı; `composer validate` başarılı; `composer audit` bilinen advisory bulmadı.
- Bu rapor için gerçek Facebook Graph API çağrısı yapılmadı; header desteği sağlayıcının güncel resmi API sözleşmesiyle staging ortamında doğrulanmalıdır.
- Sonuçlar statik/yerel incelemedir; penetrasyon testi, proxy log analizi ve dağıtık production cache testi değildir.

## Önerilen aksiyon sırası

1. Facebook access token'ı URL'den kaldırıp Authorization header davranışını provider mock testiyle güvenceye alın.
2. `SocialUserProfile::fromArray()` boolean deserialization'ını strict hale getirin ve tüm tip varyasyonlarını test edin.
3. V2-02 kapsamında daha önce belirtilen OTP cache yazma hatası düzeltmesini ayrıca uygulayın; bu raporda tekrar edilmemiştir.
