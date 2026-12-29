# SocialAuthBundle Güvenlik ve Kalite Tarama Raporu — v7

- **Tarama tarihi:** 2026-12-29
- **Kapsam:** Mevcut çalışma ağacındaki tüm `src/`, `config/`, `tests/`, `composer.json`, `README.md`, Git diff'i ve `docs/security-audit-v1.md`–`v6.md`
- **Kısıt:** Kullanıcı talebi gereği bundle kaynaklarında, konfigürasyonda veya testlerde değişiklik yapılmadı. Yalnızca bu rapor dosyası oluşturuldu.
- **Raporlama kuralı:** v1–v6'da zaten raporlanan bulgular tekrarlanmadı. Aşağıdaki maddeler yalnızca önceki raporlardan ayrıştırılabilen yeni bulgulardır.
- **Durum:** Statik kod/diff incelemesidir; canlı sağlayıcı, gerçek proxy/cache, yük veya penetrasyon testi değildir.

## Yönetici özeti

Bu turda üç yeni ve önceki raporlardan ayrıştırılabilir konu bulundu: Apple profilindeki malformed `email_verified` tipinin doğrulanmış e-posta kabul edilmesi, passwordless challenge yenilenirken eski magic-link'lerin geçerliliğini koruması ve OAuth callback state'inin uzak sağlayıcı isteğinden önce tüketilmesi nedeniyle geçici sağlayıcı hatalarında güvenli retry yapılamaması. İlk konu güvenlik kararlarını etkileyebilen veri doğrulama kusurudur; ikinci konu passwordless oturumun iptal/revocation beklentisine bağlı güvenlik ve yaşam döngüsü problemidir; üçüncü konu ise callback kullanılabilirliği ve operasyonel hata etkisidir.

## Yeni bulgular

### Orta öncelik

#### V7-01 — Apple `email_verified` alanında malformed string değeri kabul ediliyor

**Dosya:** `src/Provider/AppleProvider.php:95-103`

Apple provider şu kontrolü yapıyor:

```php
$rawVerified = $claims['email_verified'] ?? false;
$emailVerified = $email !== null && ($rawVerified === true || $rawVerified === 'true');
```

OIDC claim sözleşmesindeki boolean değer dışında gelen `"true"` string'i de doğrulanmış e-posta olarak kabul ediliyor. JWT payload'ı burada imza doğrulanmadan yalnızca decode edildiği için (bu genel OIDC/JWT bulgusu v1'de raporlanmış ve burada tekrar edilmemiştir), bozuk/yanlış tipli bir claim'in bu provider'a özgü gevşek kabulü host handler'ın e-posta ile hesap bağlama veya onboarding kararını etkileyebilir. Google, LinkedIn ve Microsoft'ta yakın zamanda yapılan strict kontroller yalnızca bu provider'ları kapsıyor; `AppleProvider` aynı sözleşmeye uymuyor.

**Etki:** Doğrudan Apple imzası sahteciliği değildir; ancak malformed claim'in verified-email güven sınırına taşınması ve provider'lar arasında tutarsız güven kararıdır. Host uygulama `hasVerifiedEmail()` değerini hesap eşleştirmede kullanıyorsa etkisi yükselir.

**Öneri:** Apple için de yalnızca strict `true` kabul edin (`$rawVerified === true`). String biçimini geriye dönük desteklemek zorunluysa açıkça belgelenmiş, güvenilir bir deserialization sınırında dönüştürün; provider JWT claim'ini doğrudan verified kabul etmeyin. `true`, `false`, `"true"`, `"false"`, `1` ve `null` test matrisi ekleyin.

### Orta öncelik / passwordless yaşam döngüsü

#### V7-02 — Yeni challenge eski magic-link'leri iptal etmiyor

**Dosya:** `src/Service/PasswordlessService.php:26-65, 128-162`

`createChallenge()` her çağrıda yeni ve rastgele bir token cache kaydı oluşturuyor (`46-57`). OTP aynı `(channel, identifier)` anahtarında önceki değerin üzerine yazılsa da önceki magic-token kaydı bilinçli olarak bulunup silinmiyor. `consumeMagicToken()` yalnızca token'ın kendi anahtarını tüketiyor (`135-142`); dolayısıyla aynı kullanıcı/identifier için art arda oluşturulan challenge'ların tamamı TTL dolana kadar geçerli kalıyor.

Bu, token'ın tek kullanımını ihlal etmez: her token kendi başına bir kez tüketilir. Ancak kullanıcı yeni bir link istediğinde önceki linklerin iptal edildiği varsayımı, hesap kurtarma/oturum açma akışlarında sık görülen bir güvenlik sözleşmesidir. Eski e-posta veya SMS linki ele geçirilmişse yeni challenge oluşturulduktan sonra da kullanılabilir. Önceki raporlardaki genel magic-token replay/atomiklik bulgusu bu spesifik **challenge rotation sırasında eski token revocation yapılmaması** davranışını kapsamıyordu.

**Etki:** Ürünün beklenen “son gönderilen link geçerlidir” politikasına göre eski linkle yetkisiz login veya stale-link kabulü; ayrıca kullanıcı birden fazla challenge isterse eşzamanlı geçerli giriş yüzeyi ve gereksiz cache tüketimi oluşur. Etki, challenge'ın yalnızca login için mi yoksa hesap kurtarma için mi kullanıldığına bağlıdır.

**Öneri:** Challenge kaydına identifier için bir generation/version veya aktif-token nonce'i bağlayın; yeni challenge oluşturulduğunda önceki magic token'ları aynı identifier generation'ı ile geçersiz kılın. Atomik revocation mümkün değilse kısa TTL ve açıkça belgelenmiş “tüm linkler TTL'ye kadar geçerli” sözleşmesi kullanın. Yeni challenge'ın eski magic link'i reddettiğini ve aynı anda istenmeyen OTP/link kombinasyonlarının kabul edilmediğini test edin.

### Düşük öncelik / kullanılabilirlik ve hata yönetimi

#### V7-03 — Callback state uzak provider isteğinden önce tüketildiği için transient hatada güvenli retry yok

**Dosya:** `src/Service/SocialAuthManager.php:195-229, 244-263`

`handleCallback()` state kaydını `consumeSessionState()` ile provider token/profile çağrısından önce siliyor (`197`). Ardından `fetchUserProfile()` dış provider'a ağ isteği yapıyor (`223-229`). Provider timeout'u, geçici 5xx'i veya başka bir `SocialAuthException` oluşursa callback başarısız oluyor; kullanıcı aynı callback'i yeniden yüklediğinde state artık bulunmadığı için `Invalid or expired OAuth state parameter` alıyor. OAuth authorization code'un tek kullanımlı olması nedeniyle callback'i körlemesine tekrar çalıştırmak zaten güvenli değildir, fakat mevcut tasarım kullanıcıyı yeni authorization başlatmaya zorluyor ve transient provider arızasında kontrollü retry/yeniden başlatma bilgisi sağlamıyor.

Bu, önceki raporlardaki state CSRF/tek kullanımlık tüketim, provider timeout ayrımı veya genel test kapsamı bulgularının tekrarı değildir; burada yeni nokta, state tüketiminin uzak yan etkiden önce yapılması ile hata sonrası akışın kurtarılamamasıdır.

**Etki:** Geçici sağlayıcı kesintilerinde gereksiz başarısız login, destek yükü ve callback yeniden yüklemelerinde sürekli hata. Bazı host handler'lar exception'ı tekrar authorization'a yönlendirmek yerine kullanıcıyı kilitli hata ekranında bırakabilir.

**Öneri:** OAuth code ve state'in tek kullanım semantiğini koruyarak hata politikasını açıkça tasarlayın: transient token/profile hatasında state'i kısa bir “failed attempt” kaydı olarak tutup yalnızca aynı callback/code için güvenli, sınırlı retry veya yeni authorization'a yönlendirme sağlayın; ya da mevcut consume-before-network davranışını bilinçli sözleşme olarak dokümante edip handler'a yeniden başlatma yanıtı verin. State'i ağ isteği sonrasına taşımak, exception/replay durumunda state replay penceresi açabileceğinden tek başına önerilmez. Timeout, 5xx ve duplicate callback testleri eklenmelidir.

## Tekrar edilmeyen önceki rapor konuları

Bu raporda aşağıdaki konular yeniden yazılmadı: OIDC/JWT imza-süre/issuer/audience doğrulama eksikleri; callback origin ve trusted proxy; hesap bağlama ve genel e-posta güveni; PKCE/nonce ve OIDC claim tutarlılığı; Facebook token/credential URL sızıntıları ve signed-request replay/formatı; passwordless genel rate-limit, input sınırı, atomiklik, cache hata yolları ve genel API entegrasyon eksikleri; dynamic provider config; duplicate provider; `rawClaims`; scope politikası; runtime dependency/container wiring; response body boyutu; timeout modeli; route allowlist; profile deserialization; Facebook hata sınıflandırması; test/CI, metadata, Graph API sürümü, redirect uyumluluğu ve genel performans.

## Yerel doğrulama notu

- Bundle dosyaları bu taramada değiştirilmedi; yalnızca `docs/security-audit-v7.md` oluşturuldu.
- İnceleme statik kaynak/diff incelemesidir. Canlı Apple/Meta/OAuth sağlayıcıları, dağıtık cache, proxy logları, load test veya pentest yapılmadı.
- Bu rapor yalnızca v1–v6'da bulunmayan maddeleri içerir; önceki bulguların hâlâ mevcut olup olmadığı burada yeniden değerlendirme maddesi olarak yazılmamıştır.
