# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v9

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut `src/`, `config/`, `tests/`, `composer.json`, `README.md`, çalışma ağacı diff'i ve `docs/security-audit-v1.md`–`v8.md`
- **Kısıt:** Kullanıcı talebi gereği bundle kaynaklarında, konfigürasyonda veya testlerde hiçbir değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1-v8'de zaten raporlanan bulgular tekrarlanmadı; yalnızca önceki maddelerden bağımsız, yeni ve doğrudan kod kanıtı olan bulgular listelendi.
- **Durum:** Statik/yerel incelemedir; canlı sağlayıcı, gerçek cache yarışları, production proxy/log, yük testi veya pentest değildir.

## Yönetici özeti

Bu turda önceki raporlarda açıkça ele alınmamış bir passwordless cache-key canonicalization çakışması bulundu. `channel` ve `identifier` değerlerinin sınırsız kabul edilmesiyle birlikte anahtarın ayraçla birleştirilmesi, farklı iki girdinin aynı OTP cache anahtarına hash'lenmesine izin veriyor. Bu, aynı cache pool'u kullanan challenge'larda cross-identifier OTP overwrite/verification davranışına yol açabilir. Önceki passwordless input-sınırı, atomiklik ve challenge-rotation maddeleri tekrar edilmemiştir; bu bulgu onların genel tekrarı değil, deterministik anahtar çakışmasıdır.

## Yeni bulgular

### Orta öncelik

#### V9-01 — Passwordless OTP cache key'i ayraç çakışmasına açık

**Dosya:** `src/Service/PasswordlessService.php:26-35, 68-78, 165-173`

`createChallenge()` ve `verifyOtp()` cache anahtarını şu bileşimden üretiyor:

```php
return self::OTP_PREFIX . hash('sha256', $channel . '|' . $identifier);
```

`channel` ve `identifier` için `|` karakterini yasaklayan bir doğrulama bulunmadığı için bu kod injective bir canonical encoding sağlamıyor. Örneğin şu iki normalize edilmiş çift aynı preimage'i üretir:

```text
channel = "a|b", identifier = "c"
channel = "a",   identifier = "b|c"
```

Her ikisi de `a|b|c` olarak hash'lenir. Saldırgan veya hatalı bir host entegrasyonu bu girdileri kullanabiliyorsa, bir identifier için oluşturulan OTP diğerinin aynı cache anahtarını overwrite edebilir; ardından diğer identifier ile yapılan doğrulama birinci challenge'ın OTP'sini tüketebilir. Bu, HMAC/hash kırılması veya cache backend'in rastgele collision'ı değildir; bundle'ın kendi sınırlandırılmamış alanları için deterministik encoding collision'ıdır.

**Etki:** Aynı cache pool'unda challenge izolasyonu bozulabilir; OTP'nin beklenmeyen identifier/channel bağlamında kabul edilmesi, meşru challenge'ın overwrite edilmesi ve kullanıcıların birbirlerini kilitlemesi mümkün olur. Pratik etki, host uygulamanın `createChallenge()`/`verifyOtp()` çağrılarına attacker-controlled channel/identifier ulaştırıp ulaştırmadığına bağlıdır. Varsayılan altı haneli OTP ve önceki rate-limit/atomiklik sorunları bu bulgunun yerine geçmez; burada sorun doğrulama yapılmadan önce cache namespace'lerinin birbirine eşitlenebilmesidir.

**Öneri:** Anahtar preimage'ini length-prefix veya güvenli structured encoding ile canonical hale getirin; örneğin `hash('sha256', json_encode([$channel, $identifier], JSON_THROW_ON_ERROR))` veya uzunlukları açıkça kodlanan bir format kullanın. Alternatif olarak desteklenen channel/identifier karakter sözleşmesinde `|` karakterini reddedin; ancak encoding'in yine de collision-safe olması tercih edilmelidir. `("a|b", "c")` ve `("a", "b|c")` için farklı anahtar üreten birim testleri ekleyin. Cache key format değişirse eski challenge'ların kontrollü biçimde geçersizleşmesi ve deployment geçişi belgelenmelidir.

## Tekrar edilmeyen önceki maddeler

- V1: OIDC/JWT doğrulaması, callback origin, hesap bağlama, PKCE kapsamı, claim tutarlılığı, token URL hassasiyeti, genel passwordless abuse/atomiklik, scope, test/performans ve dokümantasyon.
- V2: signed-request replay, OTP cache yazma hatası, passwordless input sınırları, dynamic config, duplicate provider, `rawClaims` ve redirect uyumluluğu.
- V3: http-client/rate-limiter/Twig dependency ve container wiring.
- V4: Facebook bearer token URL'i ve profile boolean cast.
- V5: cache.app bağımlılığı, response body boyutu, nonce bypass, profile identity validation, deletion `user_id`, route lookup, serialization, timeout, Graph version ve passwordless API sözleşmesi.
- V6: Facebook hata sınıflandırması ve token response schema telemetrisi.
- V7: Apple boolean claim, eski magic-link revocation'ı ve callback state retry davranışı.
- V8: config binding, ProviderConfig normalization, custom capability contract, TLS policy, provider-specific secret validation, strict config schema ve disabled provider instantiation.

## Yerel doğrulama durumu

- Bu rapor turunda bundle dosyalarında değişiklik yapılmadı; yalnızca `docs/security-audit-v9.md` oluşturuldu.
- İnceleme mevcut source/config/tests/composer/docs ve çalışma ağacı diff'i üzerinden statik olarak yapıldı.
- Bu bulgu için collision çiftlerini çalıştıran yeni test eklenmedi; kullanıcı talebi gereği test dosyaları değiştirilmedi.
