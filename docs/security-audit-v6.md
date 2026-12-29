# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v6

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut çalışma ağacındaki `src/`, `config/`, `templates/`, `tests/`, `composer.json`, `README.md`, mevcut Git diff'i ve `docs/security-audit-v1.md`–`v5.md`
- **Kısıt:** Kullanıcı talebi gereği bundle kaynaklarında, konfigürasyonda veya testlerde değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1–v5'te zaten raporlanan bulgular tekrarlanmadı. Aşağıdaki maddeler yalnızca önceki raporlardan ayrıştırılabilen yeni konulardır.
- **Sonuç:** Bu turda az sayıda, düşük etkili yeni bulgu bulundu; daha önceki yüksek/orta riskli maddelerin çoğu hâlâ mevcut olsa da burada yeniden yazılmadı.

## Yeni bulgular

### Düşük öncelik / hata ve bakım

#### V6-01 — Facebook token exchange hataları yanlışlıkla “user profile request” olarak raporlanıyor

**Dosya:** `src/Provider/FacebookProvider.php:54-65`, `src/Provider/AbstractOAuthProvider.php:77-98`

Facebook provider, token exchange isteğini `requestJsonGet($tokenUrl)` ile yapıyor. Bu yardımcı metodun hata mesajı ve dokümante edilmiş sözleşmesi ise kullanıcı profili isteğine aittir:

```php
$tokenData = $this->requestJsonGet($tokenUrl);
```

Token endpoint erişilemezse veya HTTP 4xx/5xx dönerse `requestJsonGet()` şu sınıf mesajını üretir: `[facebook] User profile request failed.` veya `[facebook] User profile request returned HTTP %d.`. Bu, gerçek token exchange aşamasını yanlış gösterir. Host uygulama bu mesajı metric, alert, audit veya kullanıcı destek akışında kullanırsa arızanın kaynağı yanlış sınıflanır; token endpoint kesintisi profil endpoint'i kesintisi gibi görünür. Ayrıca diğer provider'ların token hatalarında kullandığı güvenli `[provider] Token request failed.` / `Token exchange failed.` ayrımı Facebook için korunmaz.

Bu bulgu v4'teki Facebook access token'ın URL'de taşınması veya v1'deki token query hassasiyeti değildir; mevcut URL redaction sertleştirmesinden sonra kalan, Facebook'a özgü hata sınıflandırma/sözleşme hatasıdır.

**Etki:** Güvenlik açığı doğrudan değildir; yanlış alarm yönlendirmesi, hatalı operasyonel teşhis, provider-specific retry/alert politikasının yanlış uygulanması ve daha uzun kesinti riski oluşturur.

**Öneri:** Facebook token exchange için ayrı bir `requestTokenGet()`/genel amaçlı HTTP helper kullanın veya helper'a güvenli bir operation label verin. Token request network/status/JSON hataları `Token request failed` ya da `Token exchange failed` olarak sınıflandırılmalı; profile çağrıları `User profile request` olarak kalmalıdır. Hassas URL/secret/code içeriğini exception mesajına eklememe davranışı korunmalı ve her iki hata yolunu ayıran mock HTTP testleri eklenmelidir.

#### V6-02 — Facebook token endpoint yanıtı access token olsa bile JSON olmayan/yanlış tipli değerler için hata telemetrisi ayrıştırılmıyor

**Dosya:** `src/Provider/FacebookProvider.php:62-65`, `src/Provider/AbstractOAuthProvider.php:77-98`

Facebook token exchange, `requestJsonGet()` üzerinden yürüdüğü için `toArray(false)` sonucu yalnızca HTTP status açısından kontrol ediliyor. `requestJsonGet()` başarılı 2xx yanıtta dönen değerin access-token yanıtı sözleşmesine uygun bir object/array olduğunu doğrulamıyor; Facebook provider daha sonra `nullableString($tokenData['access_token'] ?? null)` ile eksik veya yanlış tipte değeri genel `Missing access token in response.` hatasına indiriyor. Bu, normal başarısız token yanıtı ile bozuk JSON şeması, proxy'nin yanlış 2xx içeriği ve provider contract değişikliğini ayırt edilemez hale getiriyor.

Bu, v5'teki yanıt gövdesi boyut sınırı eksikliğinin tekrarı değildir; burada konu gövde boyutu değil, Facebook token response şemasının transport helper'da açıkça doğrulanmaması ve hata türlerinin kaybolmasıdır.

**Etki:** Doğrudan authentication bypass yoktur; ancak 2xx HTML/proxy hata sayfası veya provider şema değişikliği güvenilir biçimde teşhis edilemez. Otomatik retry yanlış katmanda uygulanabilir ve incident çözüm süresi uzayabilir. `toArray(false)` kaynaklı decode hatası genel profile-request exception'ı olarak da raporlanabilir.

**Öneri:** Token endpoint için operation-specific helper kullanın: başarılı response'un associative array/object olduğunu ve `access_token` alanının non-empty string olduğunu tek yerde doğrulayın; HTTP, decode ve schema hatalarını güvenli fakat ayrı internal metric/log kodlarıyla sınıflandırın. Dışarı verilen exception mesajları secret/code/token içermemelidir. 2xx malformed JSON, scalar JSON ve missing/wrong-type `access_token` testleri eklenmelidir.

## Önceki raporlardan bilinçli olarak dışarıda bırakılan konular

Aşağıdakiler bu raporda tekrar edilmedi: OIDC/JWT imza ve süre doğrulaması; callback origin/trusted proxy; hesap bağlama ve e-posta güveni; PKCE kapsamı; OIDC nonce/claim tutarlılığı; Facebook query-string bearer/secret hassasiyeti; signed-request replay; passwordless input, atomiklik ve cache hata yolları; dynamic config; duplicate provider; `rawClaims`; runtime dependency/container wiring; scope politikası; yanıt gövdesi boyut limiti; timeout ayrımı; route/provider allowlist'i; profile deserialization; test/CI ve genel performans/dokümantasyon bulguları.

## Yerel doğrulama notu

- Bundle dosyaları bu taramada değiştirilmedi; yalnızca `docs/security-audit-v6.md` oluşturuldu.
- İnceleme statik kod/diff incelemesidir. Canlı Facebook API, proxy/telemetry sistemi, dağıtık cache, load test veya pentest yapılmadı.
- Rapor, v1–v5'teki tekrarları özellikle dışarıda bırakır; v6 maddeleri güvenlikten çok hata sınıflandırma ve operasyonel doğruluk niteliğindedir.
