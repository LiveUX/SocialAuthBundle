# SocialAuthBundle Derin Tarama ve Sertleştirme Notları (2026-12-29)

Kapsam: `src/`, `config/`, `templates/`, `tests/`, `composer.json`.
Amaç: Performans, acımasız güvenlik, bug/exploit/hata ve ölü kod temizliği.

## Uygulanan İyileştirmeler

### Güvenlik
1. **Streaming yanıt boyut koruması (`AbstractOAuthProvider::decodeBoundedJsonResponse`)**: `Content-Length` başlığı olmayan chunked/büyük yanıtlarda tüm gövde RAM'e alınmadan önce `HttpClientInterface::stream()` ile byte sayılır; 1 MiB aşıldığında `$response->cancel()` ile akış anında kesilir.
2. **Açık TLS doğrulaması ve `id_token` boyut sınırı (`AbstractOAuthProvider`)**: Token ve userinfo isteklerine `verify_peer => true`, `verify_host => true` eklendi; `decodeIdTokenClaims()` 32 KiB üzeri token'ları reddeder.
3. **OIDC Core 1.0 §3.1.3.7 uyumu (`AbstractOAuthProvider` + Google, LinkedIn, Microsoft, Apple)**:
   - `verifyOidcAudience()` hem string hem dizi `aud` destekler, çoklu `aud` durumunda `azp` zorunlu kılar.
   - `verifyOidcTimestamps()` içine `nbf` (not-before) kontrolü eklendi.
   - `MicrosoftProvider` içinde `iss` (`https://login.microsoftonline.com/{tenant}/v2.0`) doğrulaması eklendi.
   - `LinkedInProvider` içinde `iss` ve `aud` (varsa) doğrulaması eklendi.
4. **Facebook `signed_request` sertleştirme (`FacebookProvider::parseSignedRequest`)**:
   - Boş `appSecret` reddedilir.
   - `algorithm` alanı varsa yalnızca `HMAC-SHA256` kabul edilir.
   - `issued_at` alanı varsa 24 saatten eski veya 5 dakikadan ileri zamanlı payload'lar reddedilir.
5. **Dizi parametre (type confusion) koruması (`SocialAuthManager`, `SocialAuthController`)**:
   - `?state[]=x`, `?code[]=x`, `?error[]=x` ve `signed_request[]=x` gibi dizi parametrelerin Symfony `getString()` üzerinden yakalanmamış `BadRequestException` üretmesi engellendi.
   - `state` (<=128), `error` (<=128), `code` (<=2048) üst sınırları eklendi.
6. **Dinamik config değişim koruması (`SocialAuthManager`)**: Session state içine `client_secret` olmadan `config_fp = sha256(clientId)` yazılır; start ve callback arasında `client_id` değişirse akış güvenli biçimde sonlandırılır.
7. **Scope enjeksiyon koruması (`SocialAuthManager`)**: Konfigürasyondan gelen scope değerlerinde boşluk ve kontrol karakterleri filtrelenir.
8. **`avatarUrl` XSS/karışık içerik koruması (`SocialUserProfile::sanitizeHttpsUrl`)**: `javascript:`, `data:`, `http://` ve kontrol karakteri içeren URL'ler temizlenir (yalnızca `https://`, <=2048 byte). `fromArray()` içindeki string alanlarına uzunluk üst sınırı konuldu.
9. **Passwordless sertleştirmeleri (`PasswordlessService`)**:
   - Constructor'da `ttlSeconds <= 0` ve `maxAttempts <= 0` reddedilir.
   - `verifyOtp()` içinde OTP uzunluk sınırı (`<= 16`) uygulanır.
   - `consumeMagicToken()` cache'e gitmeden önce 64 karakter hex biçimini doğrular.
   - Ayrı `liveux_pwless_gen_` anahtarıyla yeni challenge üretildiğinde eski magic-link'ler geçersiz kılınır (OTP tüketiminin mevcut akışta magic-link'i kırmaması korunarak).
   - Rollback `challenge_id` karşılaştırması `hash_equals()` ile yapılır.

### Performans
1. **Request-içi config memoization + `ResetInterface` (`SocialAuthManager`)**: Dinamik `ProviderConfigProviderInterface` sonuçları tek istek boyunca bellekte önbelleklenir; `reset()` / `clearConfigCache()` ile uzun ömürlü worker'larda (FrankenPHP/RoadRunner/Swoole) istekler arası temizlenir.
2. **Erken ret kontrolleri**: `facebookDataDeletion()` içinde provider/DB çağrısından önce `signed_request` biçim/boyut kontrolü; `consumeMagicToken()` içinde cache erişiminden önce hex format kontrolü.

### Kod Temizliği / Ölü Kod
1. `AbstractOAuthProvider::requestTokenPost()` ve `requestTokenGet()` içindeki tekrar `executeTokenRequest()` yardımcı metodunda birleştirildi.
2. `templates/components/_buttons.html.twig`: Gereksiz üçlü ternary sadeleştirildi ve OAuth başlatma linklerine `rel="nofollow"` eklendi.

## Doğrulama
- `php -l` ile değiştirilen tüm bundle dosyaları kontrol edildi.
- `SocialAuthBundleTest` + `SosyalGirisTest` çalıştırıldı.
- Kalan altyapı/host kararları: tam JWKS imza doğrulaması, dağıtık Redis atomik kilit / `signed_request` idempotency cache ve `symfony/cache` runtime bağımlılık kararı.

## 2. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **OAuth yanıt güvenlik başlıkları (`SocialAuthController`)**:
   - `start()` yönlendirme yanıtına `Cache-Control: no-store, no-cache, must-revalidate, private`, `Pragma: no-cache` ve `Referrer-Policy: no-referrer` eklendi (CDN/proxy önbelleği kaynaklı OAuth Login CSRF önlemi).
   - `facebookDataDeletion()` yanıtlarına `Cache-Control: no-store` eklendi.
2. **Facebook veri silme hız sınırlaması (`SocialAuthController::facebookDataDeletion`)**:
   - `data_deletion:<ip>` anahtarıyla rate-limit koruması (HTTP 429) eklendi.
3. **Stateless / oturumsuz istek koruması (`SocialAuthManager`)**:
   - `startAuthorization()` ve `handleCallback()` içinde `$request->hasSession()` kontrolü eklendi; oturumsuz bot/tarayıcı isteklerinde yakalanmamış `SessionNotFoundException` (500) yerine kontrollü `SocialAuthException` üretilir.
4. **OIDC `exp` zorunluluğu ve sonlu sayı kontrolü (`AbstractOAuthProvider`)**:
   - OIDC Core 1.0 §2 uyarınca `id_token` içinde `exp` zorunlu kılındı; `NAN`/`INF` float değerleri `is_finite()` ile reddediliyor.
   - `decodeBoundedJsonResponse()` ve `decodeIdTokenClaims()` JSON liste (`[...]`) gövdelerini reddeder; stream döngüsündeki tekrar sadeleştirildi.
5. **Passwordless fail-closed jenerasyon ve hex normalizasyonu (`PasswordlessService`)**:
   - `generationItem` kaydı başarısız olursa token ve sahipli OTP geri alınıp `\RuntimeException` fırlatılır.
   - `consumeMagicToken()` içinde jenerasyon anahtarı yoksa/evict edildiyse fail-closed (`null`) dönülür ve büyük harf hex token'lar `strtolower()` ile normalize edilir.
6. **URL kimlik bilgisi sızıntısı koruması (`SocialUserProfile::sanitizeHttpsUrl`)**:
   - `https://user:pass@host/...` biçiminde gömülü kimlik bilgisi içeren URL'ler reddediliyor.
7. **Konfigürasyon hijyeni (`SocialAuthBundle`)**:
   - `user_handler` ve `callback_route_name` değerleri `trim()` ile temizleniyor.

## 3. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Stack-trace / Profiler sır sızıntısı koruması (`#[\SensitiveParameter]` & `__debugInfo()`)**:
   - `ProviderConfig::$clientSecret`, `PasswordlessChallenge::$otpCode` & `$magicToken`, `PasswordlessService::verifyOtp()` / `consumeMagicToken()`, `AbstractOAuthProvider::requestTokenPost()` / `decodeIdTokenClaims()` ve `FacebookProvider::parseSignedRequest()` parametrelerine `#[\SensitiveParameter]` eklendi.
   - `ProviderConfig` ve `PasswordlessChallenge` için `__debugInfo()` ile `***REDACTED***` maskelemesi eklendi.
2. **Facebook `POST` token değişimi ve `appsecret_proof` (`FacebookProvider`, `AbstractOAuthProvider`)**:
   - `FacebookProvider::fetchUserProfile()` token isteğini GET query string yerine `POST` form gövdesiyle (`requestTokenPost()`) gönderir; böylece `client_secret` ve `code` URL/loglara düşmez ve kullanılmayan `requestTokenGet()`/`executeTokenRequest()` ara katmanı temizlendi.
   - `/me` isteğine Meta'nın önerdiği `appsecret_proof = hash_hmac('sha256', $accessToken, $clientSecret)` eklendi.
   - `parseSignedRequest()` içinde `issued_at` için `isValidNumericTimestamp()` (`NAN`/`INF` reddi) ve JSON liste gövde reddi eklendi.
3. **Çapraz-claim `email`/`email_verified` izolasyonu (`AbstractOAuthProvider::resolveVerifiedEmail`)**:
   - Google, LinkedIn ve Microsoft provider'ları `email` ve `email_verified` değerlerini aynı kaynaktan (`userInfo` veya fallback `id_token`) birlikte çözer; `userInfo`'da `email_verified` olmadan gelen farklı bir e-postanın `id_token`'daki `email_verified: true` değerini miras alması engellendi.
4. **LinkedIn zorunlu OIDC `iss` ve `aud` doğrulaması (`LinkedInProvider`)**:
   - `id_token` mevcutsa `iss` ve `aud` eksiksiz zorunlu kılındı.

## 4. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Bozuk `id_token` sessiz atlama koruması (`GoogleProvider`, `LinkedInProvider`, `MicrosoftProvider`)**:
   - `tokenData['id_token']` mevcut ama decode edilemiyorsa (`expectedNonce` null olsa bile) `Invalid id_token payload.` ile fail-closed reddedilir.
2. **Sıkı OIDC `aud` dizi eleman kontrolü (`AbstractOAuthProvider::verifyOidcAudience`)**:
   - `aud` dizisindeki herhangi bir eleman string değilse (`int`, `array` vb.) `Invalid OpenID Connect audience.` fırlatılır.
3. **Provider HTTP timeout doğrulaması (`AbstractOAuthProvider::__construct`)**:
   - Doğrudan örneklenen provider'larda `timeout <= 0` veya `NAN`/`INF` değerleri `\InvalidArgumentException` ile reddedilir.
4. **Passwordless kontrol karakteri engeli (`PasswordlessService`)**:
   - `channel` ve `identifier` girdilerinde null-byte ve ASCII kontrol karakterleri (`\x00-\x1F\x7F`) reddedilir.

## 5. Tur Derin Tarama İyileştirmesi (2026-12-29)

1. **`SocialUserProfile::sanitizeHttpsUrl()` mikro-performans optimizasyonu**:
   - Aynı URL üzerinde 4 ayrı `parse_url()` çağrısı tek `parse_url()` çağrısına indirildi (`!is_array($parts)` reddi eklendi).
2. **Genel durum**: Tüm `src/`, `config/`, `templates/` ve `tests/` dosyaları 5 tur tarandı; kritik/yüksek/orta seviye güvenlik açıkları, bellek/akış DoS vektörleri, tip karmaşası bug'ları ve ölü kodlar temizlendi.

## 8. Tur (Taze Derin İnceleme) İyileştirmeleri (2026-12-29)

1. **`kernel.reset` DI etiketi eklendi (`config/services.php`)**:
   - `config/services.php` içinde `autoconfigure` kapalı olduğu için `SocialAuthManager` servisine açık `->tag('kernel.reset', ['method' => 'reset'])` eklendi. Uzun ömürlü worker'larda (FrankenPHP, RoadRunner, Swoole, Messenger) istekler arası `$dynamicConfigCache` artık gerçekten sıfırlanıyor.
2. **Dinamik `ProviderConfig` sanitizasyonu (`SocialAuthManager::sanitizeProviderConfig`)**:
   - Yalnızca statik YAML değil, `ProviderConfigProviderInterface` (admin paneli / DB) üzerinden gelen `clientId`, `clientSecret` ve `scopes` değerleri de boşluk ve ASCII kontrol karakterlerinden (`\r`, `\n`, `\0`) arındırılıyor ve `name` alanı beklenen provider adına sabitleniyor.
3. **PKCE / OIDC Nonce session-downgrade engeli (`SocialAuthManager::handleCallback`)**:
   - `supportsPkce() === true` olan provider'da session'dan `code_verifier` boş/bozuk gelirse veya `supportsNonce() === true` olan provider'da `nonce` eksik gelirse sessiz downgrade yerine fail-closed `SocialAuthException` fırlatılıyor.
4. **Bearer header enjeksiyonu ve stack-trace sızıntısı engeli (`AbstractOAuthProvider`)**:
   - `requestTokenPost()` dönüşünde `access_token` için üst uzunluk (`<= 16384`) ve kontrol karakteri (`\x00-\x1F\x7F`) reddi eklendi.
   - `requestJsonGet()` içindeki `$headers` parametresine `#[\SensitiveParameter]` eklendi (`Authorization: Bearer ...` stack-trace koruması).
5. **Ortak `requireValidSubject()` ve profil kontrol karakteri temizliği (`AbstractOAuthProvider`, 5 Provider, `SocialUserProfile`)**:
   - Beş provider'daki tekrar eden `sub`/`id` kontrolü `requireValidSubject()` (`<= 255` byte, kontrol karaktersiz) altında birleştirildi (DB `VARCHAR(255)` taşma / 500 hatası ve log injection koruması).
   - `nullableString()` ve `SocialUserProfile::fromArray()` tüm metin alanlarından ASCII kontrol karakterlerini temizliyor.
6. **Router seviyesi provider uzunluk sınırı (`config/routes.php`)**:
   - `{provider}` route requirement `[a-z0-9_-]+` yerine `[a-z0-9_-]{1,32}` yapılarak aşırı uzun URL taramaları controller/rate-limiter çalışmadan router seviyesinde 404 ile kesildi.
7. **Passwordless `targetHash` tekilleştirmesi (`PasswordlessService`)**:
   - `createChallenge()` içinde iki kez yapılan `json_encode` + `sha256` hesaplaması `targetHash()` ile teke düşürüldü.
8. **Ölü bağımlılık temizliği (`composer.json`)**:
   - Bundle içinde hiçbir yerde kullanılmayan doğrudan `psr/log` bağımlılığı `composer.json` `require` listesinden kaldırıldı.

## 9. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Apple Sign In `response_mode=form_post` ve `POST` Callback Bug Düzeltmesi (`AppleProvider`, `config/routes.php`, `SocialAuthManager`)**:
   - Apple, `name` veya `email` scope'u istendiğinde `response_mode=query` isteğini `invalid_request` ile reddedip `response_mode=form_post` zorunlu kılar. `AppleProvider::buildAuthorizationUrl()` artık `$scopes !== []` olduğunda `form_post` (scope boşsa `query`) üretiyor.
   - `liveux_social_auth_callback` route'una `POST` metodu eklendi; `SocialAuthManager::handleCallback()` HTTP metoduna göre yalnızca `POST` gövdesinden veya yalnızca `GET` query'sinden (`extractScalarCallbackParam`) parametre okuyor (parametre kirliliği olmadan).
   - Apple'ın yalnızca ilk yetkilendirmede `POST` gövdesindeki `user` JSON alanı içinde gönderdiği `firstName`/`lastName` güvenli biçimde (4 KiB sınır, kontrol karakteri temizliği, 128 karakter sınırı) `SocialUserProfile`'a işleniyor.
2. **Avatar URL SSRF / İç Ağ Koruması (`SocialUserProfile::sanitizeHttpsUrl`)**:
   - `localhost`, `*.localhost`, `*.local` alan adları ile loopback/private/link-local/reserved IP adresleri (`127.0.0.1`, `10.x`, `192.168.x`, `169.254.169.254`, `[::1]` vb.) DNS sorgusu yapmadan (0 ms maliyetle) reddediliyor.
3. **Merkezi E-Posta Biçim Doğrulaması ve `emailVerified` Tutarlılığı (`SocialUserProfile::sanitizeEmail`, `AbstractOAuthProvider::normalizeEmail`)**:
   - Hem OAuth provider'ları hem `SocialUserProfile::fromArray()` tek bir `sanitizeEmail()` doğrulamasını (`<= 254` byte, boşluksuz, tek `@`, geçerli domain yapısı) kullanıyor.
   - `fromArray()` içinde e-posta geçersiz/null olduğunda `email_verified: true` gelse bile `emailVerified` zorunlu olarak `false` yapılıyor.
4. **Provider İsim Alanı Taşma Koruması ve DRY OIDC Yardımcıları (`AbstractOAuthProvider`, Google, Facebook, LinkedIn, Microsoft)**:
   - `nullableString()` içine varsayılan `255` (ad/soyad için `128`) karakter sınırı konularak aşırı uzun sosyal profil adlarının host DB `VARCHAR` kolonlarını taşırıp 500 üretmesi önlendi.
   - Google, LinkedIn ve Microsoft'ta tekrarlanan 12 satırlık `id_token` çıkarma/doğrulama bloğu `AbstractOAuthProvider::extractAndValidateIdTokenClaims()` metodunda tekilleştirildi (kod tekrarı ve karmaşıklık azaltıldı).

## 10. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Apple `form_post` + `SameSite=Lax` Çerez Kesilmesi Çözümü (CSP-Güvenli Tek Kullanımlık Relay Bounce) (`SocialAuthManager`, `SocialAuthController`, `config/services.php`, `SocialAuthBundle`)**:
   - Safari, Firefox ve Chrome (2 dk sonrası) `appleid.apple.com` kaynaklı cross-site `POST` isteğinde `SameSite=Lax` oturum çerezini (`PHPSESSID`) göndermediği için standart session-state okuması üretimde başarısız olurdu.
   - Cross-site `POST` geldiğinde oturum çerezi gönderilmemişse, `stageFormPostRelayIfNeeded()` 64-hex `state` biçimini doğrulayıp parametreleri 30 sn TTL'li tek kullanımlık 256-bit `_relay` anahtarıyla `CacheItemPoolInterface`'e yazar (`code` URL/tarayıcı geçmişine düşmez) ve JavaScript gerektirmeyen (CSP-uyumlu) `<meta http-equiv="refresh">` + `no-store`/`no-referrer`/`X-Frame-Options: DENY` yanıtıyla aynı origin `GET` isteğine sıçratır.
   - Aynı origin `GET` isteğinde tarayıcı `SameSite=Lax` oturum çerezini ekler; `_relay` tek kullanımlık tüketilip silinir ve gerçek kullanıcı oturumundaki `state`, `nonce` ve `config_fp` CSRF kontrolleri eksiksiz doğrulanır (Login CSRF saldırısı testle doğrulandığı üzere tamamen engellenir).
2. **Query-Tabanlı Sağlayıcılarda `POST` Callback Reddi (`SocialAuthManager`)**:
   - `google`, `facebook`, `linkedin` ve `microsoft` sağlayıcılarına gelen beklenmeyen `POST` callback istekleri doğrudan reddedilerek `POST` yüzeyi yalnızca `form_post` kullanan sağlayıcılarla sınırlandı.
3. **En Az Yetki (Least Privilege) Microsoft Scope'ları ve Tek Kaynak (`SocialProvider`, `Configuration`)**:
   - `https://graph.microsoft.com/oidc/userinfo` için gereksiz olan ve kurumsal Entra ID tenant'larında fazladan Graph izin onayı çıkaran `User.Read` varsayılan scope listesinden çıkarıldı (`['openid', 'email', 'profile']`).
   - `Configuration.php` içindeki kopya scope dizileri kaldırılıp doğrudan `SocialProvider::*->defaultScopes()` bağlandı.
4. **Dokümantasyon Güncellemesi (`README.md`)**:
   - Veritabanı/admin paneli tabanlı `config_provider`, `passwordless`, Apple `SameSite=Lax` relay ve güvenlik mimarisi dokümante edildi.

## 11. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Cross-Site `POST` Relay'de Symfony `Set-Cookie` Oturum Ezme Bug'ı Düzeltildi (`SocialAuthManager::stageFormPostRelayIfNeeded`)**:
   - Gerçek Symfony HTTP isteklerinde `SessionListener` her isteğe lazy `Session` nesnesi bağladığı için `$request->hasSession()` her zaman `true` döner; ancak cross-site `POST`'ta `SameSite=Lax` çerezi gelmediğinde `$request->hasPreviousSession()` ve `$session->isStarted()` `false` olur.
   - Bu durumda `$session->get()` çağrılması boş bir oturum başlatıp yanıtla yeni `Set-Cookie: PHPSESSID=...` gönderilmesine ve kullanıcının gerçek oturumunun ezilmesine yol açardı. Artık yalnızca `$request->hasPreviousSession() || $request->getSession()->isStarted()` olduğunda session okunuyor; lazy oturum hiç başlatılmıyor (birim testiyle doğrulandı).
2. **RFC 8725 §3.1 JWT Header ve Asimetrik `alg` Allowlist Doğrulaması (`AbstractOAuthProvider::decodeIdTokenClaims`)**:
   - `id_token` JWT header bölümü zorunlu JSON nesnesi olarak decode ediliyor; yalnızca asimetrik OIDC algoritmalarına (`RS256/384/512`, `PS256/384/512`, `ES256/384/512`) izin verilerek `alg: "none"`, simetrik `HS256` key-confusion ve imzasız (`header.payload.`) token'lar reddediliyor. Base64URL `len % 4 === 1` geçersiz uzunluk kontrolü eklendi.
3. **Relay HTML Yanıtına Sıkı `Content-Security-Policy` ve Rate-Limiter KVKK IP Hash'leme (`SocialAuthController`)**:
   - `buildFormPostRelayResponse()` yanıtına `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'` eklendi.
   - `consumeRateLimit()` ham istemci IP adresini Redis/cache anahtarına açık metin yazmak yerine `sha256` özetinin ilk 32 karakterini kullanıyor (KVKK veri minimizasyonu ve IPv6 karakter uyumu).
4. **Facebook `signed_request` 32-Byte İmza Kontrolü ve Passwordless Sabit-Zamanlı Cache-Miss (`FacebookProvider`, `PasswordlessService`)**:
   - `parseSignedRequest()` boş parça ve 32 byte olmayan ham HMAC-SHA256 imzalarını erken reddediyor.
   - `PasswordlessService::verifyOtp()` cache-miss durumunda sabit-zamanlı dummy SHA-256 karşılaştırması çalıştırıyor.
5. **Uzun Token (>255 Karakter) Kesilme Regresyonu Düzeltildi (`AppleProvider`, `FacebookProvider`)**:
   - `nullableString()` varsayılan `255` karakter sınırının `AppleProvider` `id_token` (32 KiB'a kadar) ve `FacebookProvider` `access_token` (16 KiB'a kadar) değerlerini kesmemesi sağlandı; >500 karakter gerçekçi Facebook `EAAB...` ve Apple JWT token testleriyle doğrulandı.

## 12. Tur Derin Tarama İyileştirmeleri (2026-12-29)

1. **Facebook `signed_request` Replay / Tekrar Oynatma Koruması (`SocialAuthManager::consumeFacebookDeletionReplayGuard`, `SocialAuthController`)**:
   - Önceki raporlarda (`V2-01`) açık kalan 24 saatlik geçerlilik penceresi içindeki `signed_request` replay riski tamamen kapatıldı. İmza doğrulandıktan sonra `sha256(signedRequest)` özeti `86700` sn TTL ile cache'e işleniyor; aynı imzalı isteğin tekrar gönderimi `userHandler->handleDataDeletion()` çağrılmadan HTTP `409 Conflict` (`Duplicate signed_request.`) ile reddediliyor.
2. **Relay Önbelleğinde Zero-Knowledge AEAD Şifreleme (`SocialAuthManager::encryptRelayPayload` / `decryptRelayPayload`)**:
   - `form_post` geçişi sırasında 30 saniyeliğine Redis/cache'e yazılan OAuth `code`, `state` ve Apple `user` verisi artık açık metin tutulmuyor.
   - Cache'te hiç saklanmayan 256-bit `relayToken` üzerinden `hash_hkdf('sha256', ..., 'liveux-oauth-relay-aead-v1')` ile türetilen anahtarla (`sodium_crypto_secretbox` veya `aes-256-gcm`) şifrelenip doğrulanıyor; Redis belleği tamamen ele geçirilse dahi OAuth kodu veya kullanıcı adı okunamaz/değiştirilemez.
   - Ayrıca `stageFormPostRelayIfNeeded()` yalnızca küçük harf 64-hex (`^[0-9a-f]{64}$`) `state` kabul ediyor.
3. **Apple Relay Çift Rate-Limit Tüketimi Bug'ı Düzeltildi (`SocialAuthController::callback`)**:
   - Tek bir Apple girişinde cross-site `POST` ve hemen ardından gelen `GET?_relay=` adımlarının aynı `callback` kovasından 2 jeton tüketip sıkı burst limitlerinde (`limit: 1`) kullanıcıyı kilitlemesi önlendi (`callback` ve `callback_relay` ayrı kovalarla hız sınırlandırılıyor).
4. **`SocialUserProfile::__debugInfo()` ile `rawClaims` PII Maskeleme (`SocialUserProfile`)**:
   - `V2-06` kapsamında hata izleri / profiler çıktılarında tüm ham sağlayıcı verisinin dökülmesini önlemek için `__debugInfo()` içinde `rawClaims` alanı `[N claims redacted]` olarak maskelendi (`$profile->rawClaims` erişimi korundu).
5. **Taşma Korumalı `Content-Length` Kontrolü (`AbstractOAuthProvider::decodeBoundedJsonResponse`)**:
   - Boşluklu veya çok basamaklı `Content-Length` başlıklarında integer taşması riskine karşı `trim()` + basamak sayısı (`> 7`) kontrolü eklendi.

## 13. Tur — `PasswordlessService` OTP ve Magic-Link Karşılıklı İptal (`BUNDLE_YAPILACAKLAR.md` #2.1) (2026-12-29)

1. **Tek Challenge = Tek Başarılı Doğrulama (`PasswordlessService`)**:
   - `createChallenge()` içinde OTP kaydına açık metin token yerine yalnızca `token_key` (`liveux_pwless_tok_<sha256>`) referansı eklendi.
   - `verifyOtp()` başarılı olduğunda yalnızca `OTP_PREFIX` değil, ilişkili `TOKEN_PREFIX` ve aktif `GENERATION_PREFIX` (`challenge_id` sahiplik kontrolüyle) birlikte siliniyor; böylece OTP ile giriş yapıldıktan sonra aynı e-postadaki magic-link tekrar kullanılamıyor ve Redis'te yetim token kaydı kalmıyor.
   - `consumeMagicToken()` başarılı olduğunda yalnızca `TOKEN_PREFIX` değil, aktif `GENERATION_PREFIX` ve aynı `challenge_id`'ye ait `OTP_PREFIX` kaydı da birlikte siliniyor; böylece magic-link ile giriş yapıldıktan sonra 6 haneli OTP tekrar kullanılamıyor.
   - Artık kullanılmayan `otpCacheKey()` / `generationCacheKey()` sarmalayıcıları temizlendi.
2. **Test Güncellemesi (`SocialAuthBundleTest`)**:
   - OTP doğrulaması sonrası magic-link reddi ve magic-link kullanımı sonrası OTP reddi birim testleriyle doğrulandı.
