# Web B - Cấu hình Cross-Site Sync

## 📍 Vị trí cấu hình

### Settings Page Location

**WordPress Admin** → **GPT Translate** → **Settings**  
Hoặc: **WordPress Admin** → `admin.php?page=plgt-settings`

Scroll xuống section **"Cross-Site Sync Settings"**

---

## ⚠️ QUAN TRỌNG: Web B KHÔNG CẦN GENERATE KEYS!

**Web B không cần generate RSA keys!**

- ✅ Web A gửi public key trong header của mỗi request
- ✅ Web B verify signature bằng public key đó
- ✅ Web B chỉ cần verify, không cần sign

---

## 🔧 Các Settings

### 1. IP Whitelist (Optional)

**Mục đích:** Giới hạn IP addresses được phép sync

**Cách dùng:**
- Nhập IP addresses (mỗi IP một dòng)
- Để trống nếu muốn cho phép tất cả IPs

**Ví dụ:**
```
192.168.1.1
10.0.0.1
203.0.113.0
```

**Lưu ý:**
- Chỉ nên dùng nếu network setup không đủ secure
- Nếu đã có HTTPS + RSA signature, có thể bỏ qua

---

### 3. Store Client Public Keys

**Mục đích:** Tự động lưu public keys từ Web A

**Default:** Tắt (0)

**Khi bật:**
- Public keys từ Web A sẽ được lưu vào database
- Có thể xem và xóa trong "View Stored Client Keys"
- Chỉ để tham khảo, không ảnh hưởng authentication

**Khi tắt:**
- Keys không được lưu
- Vẫn verify signatures bình thường

---

### 4. Enable Sync Logging

**Mục đích:** Bật/tắt logging chi tiết cho sync operations

**Default:** Bật (1)

**Log file:**
- `wp-content/uploads/plgt-logs/plgt-cross_site_sync-YYYY-MM-DD.log`
- Hoặc `wp-content/debug.log` nếu `WP_DEBUG_LOG` enabled

**Log levels:**
- `info`: Successful syncs, authentication
- `warning`: Authentication failures, import warnings
- `error`: Import failures, translation errors
- `debug`: Detailed debugging (chỉ khi WP_DEBUG enabled)

---

## 📋 Cách cấu hình

### Bước 1: Vào Settings

1. Vào **WordPress Admin**
2. Click **GPT Translate** (sidebar menu)
3. Click **Settings**

### Bước 2: Tìm Section

Scroll xuống đến section **"Cross-Site Sync Settings"**

### Bước 3: Cấu hình

1. **Web A Public Key** (optional):
   - Copy public key từ Web A's settings
   - Paste vào textarea
   - **Recommended:** Để trống (dùng key từ header)

2. **IP Whitelist** (nếu cần):
   - Nhập IP của Web A (mỗi IP một dòng)
   - Để trống nếu không cần

3. **Store Client Keys** (optional):
   - Check nếu muốn lưu keys
   - Uncheck nếu không cần

4. **Enable Logging**:
   - Check để bật logging
   - Uncheck để tắt logging

### Bước 4: Save

Click **"Save Changes"** ở cuối trang

---

## 👀 View Stored Client Keys

Nếu đã bật "Store Client Public Keys" và có keys được lưu:

1. Vào Settings page
2. Click link **"View Stored Client Keys (X)"** trong section description
3. Xem danh sách các stored keys
4. Có thể xóa keys nếu cần

---

## 🔐 Authentication Flow

### Automatic (Không cần config)

1. **Web A** gửi request với:
   - `X-Public-Key`: Public key của Web A (base64 encoded)
   - `X-Signature`: RSA signature (base64 encoded)
   - `X-Timestamp`: Unix timestamp
   - `X-Nonce`: Random nonce
   - Body: Post data (JSON)

2. **Web B** tự động:
   - ✅ Decode public key từ header
   - ✅ Verify timestamp (replay attack prevention)
   - ✅ Verify nonce (replay attack prevention)
   - ✅ Verify RSA signature bằng public key
   - ✅ Check IP whitelist (nếu đã config)
   - ✅ Store key (nếu setting được bật)

3. **Nếu verify thành công:**
   - Import post data
   - Translate content
   - Return success

---

## 🛡️ Security

### Automatic Protection

- ✅ **RSA Signature Verification**: Tất cả requests phải có valid signature
- ✅ **Timestamp Validation**: Chỉ chấp nhận requests trong 5 phút
- ✅ **Nonce Validation**: Mỗi nonce chỉ dùng được 1 lần
- ✅ **HTTPS Support**: Nên sử dụng HTTPS cho production

### Optional Protection

- 🔒 **IP Whitelist**: Giới hạn IP addresses (nếu cần)
- 📝 **Logging**: Track tất cả sync operations

---

## ❓ FAQ

### Q: Web B có cần generate RSA keys không?

**A: KHÔNG!** Web B không cần generate keys. Web B chỉ verify signatures từ Web A bằng public key mà Web A gửi trong header.

### Q: Làm sao để xem stored client keys?

**A:** Vào Settings → Section "Cross-Site Sync Settings" → Click link "View Stored Client Keys" (nếu có keys được lưu)

### Q: IP Whitelist có bắt buộc không?

**A: KHÔNG!** IP Whitelist là optional. Nếu đã có HTTPS + RSA signature, có thể không cần IP whitelist.

### Q: Logs được lưu ở đâu?

**A:** 
- `wp-content/uploads/plgt-logs/plgt-cross_site_sync-YYYY-MM-DD.log`
- Hoặc `wp-content/debug.log` nếu `WP_DEBUG_LOG` enabled

---

## 📝 Summary

**Web B chỉ cần:**

1. ✅ **Bật plugin** - Tự động enable REST API endpoint
2. ⚙️ **Config settings** (optional):
   - IP Whitelist (nếu cần)
   - Store Client Keys (nếu muốn)
   - Enable Logging (recommended)
3. ✅ **Sẵn sàng nhận sync** - Không cần generate keys!

**Web B KHÔNG CẦN:**
- ❌ Generate RSA keys
- ❌ Share public key với Web A
- ❌ Config keys trong settings

---

## 🧪 Testing

1. Test sync từ Web A sang Web B
2. Check logs trong `wp-content/uploads/plgt-logs/`
3. Verify post được import và translate đúng
4. Check authentication trong logs

---

## 🔍 Troubleshooting

### Sync fails với "Invalid signature"

- Check xem Web A có gửi đúng public key không
- Check xem Web A có sign đúng data không (timestamp + nonce + body)
- Check logs để xem chi tiết

### Sync fails với "IP not allowed"

- Check IP Whitelist settings
- Thêm Web A's IP vào whitelist
- Hoặc để trống whitelist (allow all IPs)

### No logs

- Check "Enable Sync Logging" setting
- Check file permissions cho log directory
- Check `WP_DEBUG_LOG` setting
