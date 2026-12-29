# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v1

- **Tarama tarihi:** 2026-12-28
- **Kapsam:** `src/`, `config/`, `templates/`, `tests/`, `composer.json`, `README.md`
- **Amaç:** Performans, güvenlik, doğruluk, kullanılmayan kod ve test/dağıtım kalitesi değerlendirmesi.
- **Durum:** Bu rapor kod incelemesi ve yerel statik kontroller sonucudur; harici sağlayıcılarla canlı entegrasyon testi veya profesyonel penetrasyon testi değildir.

## Yönetici özeti

Bundle'ın temeli olumlu: OAuth state tek kullanımlık kullanılıyor, Google ve Microsoft için PKCE mevcut, callback hata yanıtlarında state doğrulanıyor, HTTP istekleri zaman aşımıyla sınırlanmış ve Facebook imzalı silme isteği HMAC ile kontrol ediliyor. Buna rağmen hesap bağlama güveni, tam OIDC token doğrulaması, callback origin'i, parola gerektirmeyen girişin kötüye kullanım sınırları ve test kapsamı canlı kullanıma geçiş öncesi ele alınmalı.

## Bu taramada uygulanan düzeltmeler

1. `SocialAuthManager`: OAuth hata callback'lerinde de state kontrolü yapılıyor; sağlayıcı kontrollü `error_description` kullanıcı hata mesajına taşınmıyor.
2. `SocialAuthManager`: Aynı sağlayıcı için birden çok açık giriş denemesi destekleniyor; kayıtlar 10 dakika sonra temizleniyor ve oturum başına 5 denemeyle sınırlanıyor.
3. `MicrosoftProvider`: `preferred_username` artık e-posta sahipliği kanıtı sayılmıyor; doğrulanmış e-posta için açık `email_verified === true` şartı aranıyor.
4. Google ve LinkedIn `email_verified` alanlarında truthy string/yanlış tiplerin `true`'ya dönüşmesi önlendi.
5. HTTP istemci exception'ları ve OAuth token endpoint hata metinleri, URL/credential/bearer token sızdırmamak için genel mesajlarla değiştirildi.
6. Parola gerektirmeyen girişte cache yazma başarısızlığı artık başarı gibi dönmüyor; ikinci kayıt yazılamazsa ilk kayıt temizleniyor.
7. Composer metadata'sına kullanılan `ext-mbstring` bağımlılığı eklendi.
8. Facebook token endpoint çağrısının metodu korunarak değiştirilmedi; hata metni gerekçesiz yanlışlıkla POST varsayımıyla değiştirilmek yerine mevcut GET davranışı muhafaza edildi.
9. State çakışması / callback hata kontrolü ve Microsoft e-posta güveni için testler eklendi.
10. Facebook `signed_request` boyutu için 64 KiB üst sınırı eklendi.

## Bulgular ve önerilen işler

### Yüksek öncelik

#### 1. OIDC ID token imza ve süre doğrulaması eksik

`src/Provider/AbstractOAuthProvider.php` içindeki `decodeIdTokenClaims()` JWT'nin yalnızca payload bölümünü Base64URL decode eder. İmza, `exp`, `iat` ve standart claim kontrolleri uygulanmıyor. Google/Microsoft/LinkedIn token endpoint'inden doğrudan TLS yanıtı alınması riski düşürür; Apple sağlayıcısı ise ID token claim'lerini doğrudan profil kimliğinde kullanır. Bu, OIDC doğrulamasının tamamı değildir ve endpoint/proxy/sağlayıcı entegrasyonu bozulursa güven sınırını zayıflatır.

**Öneri:** İmzayı provider JWKS üzerinden doğrulayın; izin verilen algoritmaları sabitleyin; `iss`, `aud` (string veya desteklenen audience listesi), `exp`, `iat`, `nonce` ve gerekiyorsa `azp` doğrulayın. JWKS cache kullanıp anahtar döndürmeyi destekleyin. Güvenilir, bakımı aktif JWT/OIDC kütüphanesi tercih edin; elle kriptografik doğrulama yazmayın.

#### 2. Callback URL origin'i host/proxy konfigürasyonuna bağlı

`src/Service/SocialAuthManager.php::generateCallbackUrl()` router context üzerinden mutlak URL üretir. Uygulama gelen Host veya güvenilmeyen proxy başlıklarına göre context oluşturuyorsa OAuth authorize isteğinde beklenmeyen host üretilebilir. Etki, OAuth sağlayıcı callback URI ayarlarının gevşek olmasına bağlıdır.

**Öneri:** Callback base URL'ini açıkça yapılandırılabilir sabit origin'den üretin veya güvenilir host/proxy allowlist'i uygulayın. OAuth konsolunda callback URL'lerini tam eşleşmeyle tanımlayın; wildcard kullanmayın.

#### 3. Otomatik hesap bağlama politikası uygulama tarafında açıkça güvenli olmalı

Bundle yalnızca profile verir. Host handler e-posta ile mevcut hesaba otomatik bağlama yaparsa `emailVerified` kararına güvenmektedir. Microsoft için risk azaltıldı; ancak her sağlayıcı claim semantiği, hesap bağlama politikası ve e-posta değişimi ayrı doğrulanmalıdır.

**Öneri:** Sağlayıcı kimliğini `(provider, providerUserId)` birleşimiyle birincil eşleştirin. E-posta ile bağlama ancak sağlayıcının doğrulanmış e-posta claim'i varsa ve yerel politika izin veriyorsa yapılmalı; yüksek riskli hesaplarda mevcut oturum/ek doğrulama isteyin. `SocialUserProfile::hasVerifiedEmail()` tek başına otomatik hesap birleştirme kararı olarak kullanılmamalı.

### Orta öncelik

#### 4. PKCE sağlayıcı kapsamı

Google ve Microsoft PKCE kullanıyor; Facebook, LinkedIn ve Apple kullanmıyor. Sağlayıcıların güncel destekleri doğrulanarak mümkün olan tüm sağlayıcılara `S256` eklenmesi önerilir. PKCE, authorization code yakalanması/yeniden kullanımı riskini azaltır.

#### 5. Başarılı token endpoint yanıtında OIDC claim zorunluluğu ve tutarlılığı

Google ve LinkedIn, `id_token` yok veya çözümlenemiyor olsa da userinfo ile devam edebiliyor; Microsoft da id token claim'leri boşsa nonce/audience kontrolünü atlayabiliyor. OIDC akışında id token/nonce zorunluluğu ve userinfo `sub` ile id-token `sub` eşleşmesi açıkça tanımlanmalı. Provider ürünlerinin gerçek protokol davranışıyla uyumlu test edilmeli.

#### 6. Facebook token query-string hassasiyeti

Facebook OAuth token endpoint çağrısı, mevcut uygulamada `client_secret` ve `code` değerlerini URL query'sinde taşır. HTTPS olsa da URL'ler HTTP debug loglarına, tracing ve proxy kayıtlarına girebilir.

**Öneri:** Meta'nın güncel resmi endpoint gereksinimini doğrulayın; endpoint destekliyorsa credential/code değerlerini POST body'ye taşıyın. Desteklemiyorsa HTTP client/proxy/access loglarında query değerlerini redakte edin ve loglamayı azaltın. Uygun kısa ömürlü code ile olası sızıntı etkisini sınırlayın.

#### 7. PasswordlessService güvenlik sınırları

Servis OTP/magic link üretir fakat gönderim, controller, kullanıcıya yanıt standardizasyonu ve challenge oluşturma rate-limit'i sağlamaz. OTP deneme sayısı challenge başına sınırlıdır; dağıtık cache ortamındaki atomik olmayan read/modify/write eşzamanlı denemelerde limit aşımına izin verebilir. Magic token tek kullanımlığı da cache `get` ardından `delete` işlemlerinin atomikliğine bağlıdır.

**Öneri:** Challenge oluşturma ve doğrulama için IP + normalize identifier limitleri, kullanıcı varlığı sızdırmayan yanıtlar, bildirim kanalı limitleri, harcama/izleme ve tercihen atomik Redis Lua/lock veya atomik cache tüketim mekanizması ekleyin. Cache backend davranışını dokümante edin.

#### 8. Provider scope ayarları fazla serbest

Kullanıcı konfigürasyonundaki `scopes` doğrudan authorize URL'e eklenir. Yanlış/çok geniş scope gizlilik ve onay yüzeyini büyütebilir.

**Öneri:** Sağlayıcı bazlı varsayılan minimum scope'ları dokümante edin, izin verilen scope listesi ve tip/boşluk doğrulaması ekleyin; sadece gerçekten ihtiyaç duyulan scope'ları isteyin.

### Düşük öncelik / kalite

#### 9. Test kapsamı

Var olan tek PHPUnit dosyası temel URL üretimi, bazı state ve OTP akışlarını test ediyor. Başarılı token/profile akışı, HTTP hata ve timeout, süre aşımı, callback host, imza/claim doğrulaması, rate limiter, container/config wiring, cache save hatası ve concurrency testleri eksik.

**Öneri:** Provider başına mock HTTP testleri, Symfony container/config entegrasyon testi, statik analiz (PHPStan/Psalm), format/lint ve desteklenen Symfony sürümleri için CI matrisi ekleyin.

#### 10. Ürün dokümantasyonu uyumsuzluğu

`README.md` üç sağlayıcı ve sadece Google PKCE diyor; kod beş sağlayıcı içeriyor. Passwordless servisi, Microsoft/Apple ayarları, proxy/canonical URL gereksinimleri ve host handler güvenlik sözleşmesi yeterince açıklanmıyor.

**Öneri:** README ve örnek konfigürasyonu gerçek davranışla eşitleyin; her provider için callback URI, scope, secret/anahtar üretimi ve e-posta doğrulama semantiği ekleyin.

#### 11. Performans

Akış ağırlıklı olarak dış sağlayıcı HTTP gecikmesine bağlı; HTTP isteklerinde timeout var ve sabit küçük provider sayısı için konfigürasyon taraması önemsiz. Kullanıcı profili için token exchange + userinfo istekleri gereken provider'larda iki ardışık ağ çağrısı kaçınılmaz olabilir. Güvenlikten ödün vermeden kullanıcı profilini cache'lemek çoğu giriş akışında doğru değildir.

**Öneri:** Önce üretim telemetrisiyle p50/p95/p99 ölçün. Güvenli bağlantı reuse, düşük ama gerçekçi timeout, hassas veri redaksiyonu ve sağlayıcı hata metrikleri ekleyin. Kullanıcıya ait profile/token yanıtlarını ortak cache'e koymayın. JWT JWKS eklenirse yalnız JWKS anahtarlarını kısa/orta TTL ile cache'leyin.

## Ölü kod değerlendirmesi

İncelenen küçük kod tabanında güvenle kaldırılabilecek açıkça ölü production kod bulunmadı. `PasswordlessService`, `getEnabledProviders()` ve profile dönüşüm metotları bundle dışı host uygulamasının kullanımı için public API olabilir; dahili çağrısı yok diye silinmemelidir. API kullanımı dokümantasyon ve entegrasyon testleriyle doğrulanmalı.

## Kontroller

- PHP CLI: 8.4.15
- `php -l`: 22 PHP dosyasının tamamı geçti.
- `composer validate --no-check-publish`: geçti.
- PHPUnit 13.5.6: `10 tests`, `41 assertions` başarılı.
- Composer kurulumunda önce lock dosyası yoktu; doğrulama için `composer.lock` oluşturuldu.
- Canlı sağlayıcı entegrasyonu, dependency vulnerability audit ve penetrasyon testi yapılmadı.

## Üretim öncesi kontrol listesi

- [ ] OIDC/JWT imza ve claim doğrulaması ekle + provider testleri
- [ ] Sabit callback origin ve trusted proxy/host allowlist doğrula
- [ ] Tüm provider e-posta doğrulama semantiğini resmi dokümana göre kontrol et
- [ ] Host handler'da e-posta ile otomatik bağlama politikasını gözden geçir
- [ ] PKCE sağlayıcı desteğini ve güncel endpoint davranışını doğrula
- [ ] Passwordless abuse/rate-limit ve atomik tek kullanım stratejisi ekle
- [ ] Test, statik analiz ve Symfony sürüm CI matrisini kur
- [ ] README/config örneklerini güncelle
- [ ] `composer audit` ve canlıya yakın staging testi çalıştır
