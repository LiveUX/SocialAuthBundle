# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v8

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut `src/`, `config/`, `tests/`, `composer.json`, `README.md`, çalışma ağacı diff'i ve `docs/security-audit-v1.md`–`v7.md`
- **Kısıt:** Kullanıcı talebi gereği bundle kaynaklarında, konfigürasyonda veya testlerde değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1–v7'de raporlanan bulgular tekrar edilmedi. Aşağıdaki bulgu, önceki OAuth state/parametre, signed-request replay/format, genel hata sınıflandırması ve rate-limit maddelerinden ayrıdır.
- **Durum:** Statik/yerel incelemedir; canlı Facebook entegrasyonu, proxy/WAF log analizi ve penetrasyon testi değildir.

## Yönetici özeti

Bu turda yalnızca bir yeni ve doğrudan gözlenen bulgu doğrulanmıştır: Facebook data-deletion endpoint'i, imzalı isteğin ayrıntılı parse hatasını doğrudan JSON yanıtına taşımaktadır. Bu durum imza doğrulamasını aşmaz ve uygulama sırrını döndürmez; ancak dışarıdan gözlenebilir parser/validation oracle'ı oluşturur ve endpoint'in hata sözleşmesini gereksiz yere ayrıntılandırır.

## Yeni bulgu

### Düşük öncelik — bilgi sızıntısı / hata sözleşmesi

#### V8-01 — Facebook data-deletion callback'i parse hata ayrıntılarını istemciye yansıtıyor

**Dosyalar:** `src/Controller/SocialAuthController.php:81-90`, `src/Provider/FacebookProvider.php:104-138`

`facebookDataDeletion()` provider'ın `parseSignedRequest()` metodunu çağırdıktan sonra bütün `SocialAuthException` mesajlarını doğrudan JSON response'a koyuyor:

```php
} catch (SocialAuthException $e) {
    return new JsonResponse(['error' => $e->getMessage()], Response::HTTP_BAD_REQUEST);
}
```

`parseSignedRequest()` ise dışarıdan ayırt edilebilir şekilde `Invalid signed_request format`, `Invalid signed_request encoding`, `signed_request signature mismatch`, `Invalid signed_request JSON payload` ve `Invalid signed_request payload type` mesajları üretiyor. Böylece saldırgan, aynı endpoint'i denemelerle imza hatası, Base64/format hatası ve JSON parse hatası arasında ayırt edebiliyor. Mesajlarda app secret görünmediği için bu doğrudan secret disclosure veya signature bypass değildir; ancak signed-request doğrulama pipeline'ının ayrıntılı davranışını açığa çıkaran bir validation oracle, gereksiz reconnaissance ve yüksek hacimli hatalı isteklerde operasyonel gürültü oluşturur. Ayrıca provider iç hata mesajlarının public API sözleşmesine bağlanması, ileride eklenecek bir hata mesajında hassas ayrıntı sızdırma riskini artırır.

**Etki:** Düşük. İmzasız bir istek yine reddedilir; tek başına kullanıcı silme işlemi veya authentication bypass sağlamaz. Etki, hata ayrıntılarının log/monitoring veya dış entegrasyonlarca farklı yorumlanmasına ve endpoint'in parser davranışının uzaktan fingerprint edilmesine ilişkindir.

**Öneri:** Dış yanıtı sabit ve ayrıntısız bir hata ile sınırlandırın (ör. `Invalid signed_request`, HTTP 400). Ayrıntılı hata sınıfını yalnızca redakte edilmiş internal metric/log event'ine taşıyın; raw request, payload, signature veya app secret kaydetmeyin. Meta'nın beklediği başarı/hata response sözleşmesini staging'de doğrulayın ve format, encoding, signature, JSON ve payload-type hatalarının hepsinin aynı public error contract'a map edildiğini test edin.

## Tekrar edilmeyen önceki bulgular

Aşağıdaki konular bu raporda yeniden bulgu olarak açılmadı: OIDC/JWT doğrulama ve nonce/claim tutarlılığı; callback origin ve callback parametre cardinality/response mode/code sınırları; hesap bağlama ve profile doğrulama; PKCE ve scope politikası; Facebook token/access-token URL hassasiyeti, token schema ve V6/V7 hata sınıflandırması; signed-request replay, boyut ve `user_id` formatı; passwordless abuse, atomiklik, cache hata yolları ve namespace; dynamic config, duplicate provider ve route allowlist; raw claims/serialization; runtime dependency/container wiring; timeout/response body sınırları; provider transport testleri; genel test, performans, metadata, version ve dokümantasyon maddeleri.

## Yerel doğrulama notu

- Bundle dosyaları bu turda değiştirilmedi; yalnızca `docs/security-audit-v8.md` oluşturuldu.
- İnceleme `src/`, `config/`, `tests/`, `composer.json`, `README.md` ve mevcut çalışma ağacı diff'i üzerinden yapıldı.
- Canlı Facebook callback'i, gerçek web/proxy logları, dağıtık cache, load test veya pentest çalıştırılmadı.
