# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v13

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut `src/`, `config/`, `tests/`, `composer.json`, `README.md`, çalışma ağacı diff'i ve `docs/security-audit-v1.md`–`v12.md`
- **Kısıt:** Bundle kaynaklarında, konfigürasyonda, testlerde veya Composer dosyalarında değişiklik yapılmadı. Yalnızca bu rapor oluşturuldu.
- **Raporlama kuralı:** v1–v12'de raporlanan konular tekrarlanmadı. Aşağıdaki madde, önceki genel passwordless/cache atomikliği maddelerinden farklı olarak mevcut diff'te eklenen belirli rollback yarışını raporlar.
- **Durum:** Statik/yerel incelemedir; canlı provider entegrasyonu, dağıtık cache yarışı, production log/proxy analizi, yük testi veya pentest değildir.

## Yönetici özeti

Bu turda bir yeni ve doğrudan kod kanıtlı bulgu doğrulandı. `PasswordlessService::createChallenge()` içinde ikinci cache kaydı başarısız olduğunda yapılan OTP anahtarı silme işlemi, eşzamanlı başka bir challenge'ın OTP kaydını da silebilir. Bu, v1–v12'deki genel cache atomikliği, yazma hatası ve challenge-rotation konularının tekrarı değildir: sorun, mevcut diff'te eklenen hata geri alma adımının sahiplik kontrolü olmadan ortak anahtarı silmesidir.

## Yeni bulgu

### Orta öncelik — hata yolu / eşzamanlılık / kullanılabilirlik

#### V13-01 — Magic-token yazma hatasının rollback'i eşzamanlı challenge'ın OTP'sini silebilir

**Dosya ve satırlar:** `src/Service/PasswordlessService.php:34-56` (özellikle 54–55)

`createChallenge()` önce `(channel, identifier)` için ortak OTP anahtarına challenge A'yı kaydeder. Daha sonra challenge A'nın rastgele magic-token kaydını kaydetmeye çalışır. Token kaydı başarısız olursa şu rollback çalışır:

```php
if (!$this->cachePool->save($tokenItem)) {
    $this->cachePool->deleteItem($otpKey);
    throw new \RuntimeException(...);
}
```

Ancak OTP anahtarının hâlâ challenge A'ya ait olduğu doğrulanmıyor. Şu interleaving mümkündür:

1. A, OTP anahtarına A'nın hash'ini yazar.
2. B, aynı normalize edilmiş `(channel, identifier)` için yeni OTP anahtarına B'nin hash'ini yazar.
3. A'nın token kaydı başarısız olur.
4. A, ortak `$otpKey`'i siler; bu artık B'nin geçerli OTP kaydıdır.

B'nin `createChallenge()` çağrısı başarılı şekilde dönmüş olsa bile OTP'si kaybolur ve kullanıcı doğrulaması başarısız olur. Dağıtık cache veya paylaşılan cache pool'unda bu yarış, geçici backend yazma hatası, retry veya yüksek eşzamanlı challenge isteği sırasında tetiklenebilir. Aynı identifier için challenge üretme yetkisi saldırganca kontrol edilebiliyorsa, bu davranış hedefli bir OTP kullanılabilirlik saldırısına dönüşebilir; aksi durumda kullanıcıların geçerli kodlarının rastgele iptal edilmesine ve bildirim/yeniden gönderim yüküne yol açar.

Bu bulgu, önceki raporlardaki genel `save()` hata kontrolü veya atomik tüketim eksiklerinin yeniden ifade edilmesi değildir. Önceki diff'te eklenen **başarısız ikinci yazmada ilk kaydı silme** davranışının, yeni bir yazarı silme/rollback sahipliği kontrolü olmadan uygulanmasından kaynaklanır.

**Etki:** Orta. OTP doğrulamasında beklenmeyen başarısızlık, kullanıcı kilitlenmesi ve gereksiz yeniden gönderim maliyeti; uygun eşzamanlı/identifier kontrollü endpoint'te hedefli DoS olasılığı. Kimlik doğrulama bypass'ı gösterilmemiştir.

**Öneri:** Rollback yalnızca silinmek istenen OTP kaydının hâlâ bu challenge'a ait olduğu atomik biçimde doğrulanırsa yapılmalı; bunun için cache backend'in compare-and-delete/transaction/lock mekanizması veya challenge generation/version içeren değer kullanılmalıdır. Alternatif olarak OTP ve magic-token kayıtlarını tek atomik backend işlemi/transaction ile oluşturun; iki aşamalı cache yazımı kaçınılmazsa rollback'in başka bir challenge'ı silmeyeceği açık bir sahiplik protokolü uygulayın. Eşzamanlı A/B senaryosu ve token-save failure testleri eklenmelidir.

## Yeni bulgu yok sayılan, tekrarlanmayan alanlar

OIDC/JWT doğrulama sınırları; callback origin, state ve parametre davranışları; hesap bağlama ve e-posta güveni; PKCE/scope politikaları; provider response/token taşıma ve redirect sorunları; Facebook signed-request kontrolleri; passwordless input, rate-limit, genel atomiklik, token replay ve challenge rotation; dynamic config ve duplicate provider; raw claims/serialization; dependency/container wiring; response-body/timeout; route/provider allowlist; test/CI, metadata ve dokümantasyon konuları v1–v12'de ele alındığı için burada yeniden raporlanmamıştır.

## Doğrulama ve sınırlar

- `src/`, `config/`, `tests/` ve `composer.json` değiştirilmedi; yalnızca `docs/security-audit-v13.md` oluşturuldu.
- Mevcut Git diff'i özellikle `PasswordlessService` içindeki yeni `save()` hata ve rollback yoluyla birlikte incelendi.
- Bu sonuç statik kod incelemesidir; gerçek cache backend'inde yarış veya production davranışı çalıştırılarak doğrulanmamıştır.
