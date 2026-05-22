# Cross-Site Sync Server (Web B) - Configuration

## Cấu hình

### 1. Vào Settings Page

1. Vào **WordPress Admin** → **Settings** → **Polylang GPT Translate**
2. Scroll xuống section **"Cross-Site Sync Settings"**

### 2. Các Settings

#### IP Whitelist (Optional)
- **Mục đích**: Giới hạn IP addresses được phép sync
- **Cách dùng**: Nhập IP addresses (mỗi IP một dòng)
- **Ví dụ**:
  ```
  192.168.1.1
  10.0.0.1
  203.0.113.0
  ```
- **Lưu ý**: Để trống nếu muốn cho phép tất cả IPs

#### Store Client Public Keys
- **Mục đích**: Tự động lưu public keys từ Web A
- **Default**: Tắt
- **Khi bật**: Public keys từ Web A sẽ được lưu để tham khảo sau này

#### Enable Sync Logging
- **Mục đích**: Bật/tắt logging chi tiết cho sync operations
- **Default**: Bật
- **Log file**: `wp-content/uploads/plgt-logs/plgt-cross_site_sync-YYYY-MM-DD.log`

### 3. View Stored Client Keys

1. Vào **WordPress Admin** → **Settings** → **Polylang GPT Translate**
2. Click link **"View Stored Client Keys"** (nếu có keys được lưu)
3. Có thể xem và xóa các stored keys

## Authentication Flow

### Không cần cấu hình keys cho Web B

**Web B không cần generate keys!** 

Web B chỉ cần **verify** RSA signatures từ Web A:

1. **Web A** gửi request với:
   - RSA signature (tạo bằng private key của Web A)
   - Public key của Web A (trong header `X-Public-Key`)
   - Timestamp, Nonce

2. **Web B** verify:
   - Decode public key từ header
   - Verify signature bằng public key đó
   - Check timestamp (replay attack prevention)
   - Check nonce (replay attack prevention)

3. **Web B** có thể optional:
   - Store public key nếu setting được bật
   - Check IP whitelist nếu đã config

## Security

### Automatic Protection

- ✅ **RSA Signature Verification**: Tất cả requests phải có valid signature
- ✅ **Timestamp Validation**: Chỉ chấp nhận requests trong 5 phút
- ✅ **Nonce Validation**: Mỗi nonce chỉ dùng được 1 lần
- ✅ **HTTPS**: Nên sử dụng HTTPS cho production

### Optional Protection

- 🔒 **IP Whitelist**: Giới hạn IP addresses (nếu cần)
- 📝 **Logging**: Track tất cả sync operations

## Notes

1. **Web B không cần private key**: Chỉ Web A cần private key để sign requests
2. **Public key storage**: Optional - chỉ để tham khảo, không ảnh hưởng authentication
3. **IP Whitelist**: Optional - nếu network setup đã secure, có thể bỏ qua

## Testing

1. Test sync từ Web A sang Web B
2. Check logs trong `wp-content/uploads/plgt-logs/`
3. Verify post được import và translate đúng

## Troubleshooting

### Sync fails với "Invalid signature"
- Check xem Web A có gửi đúng public key không
- Check xem Web A có sign đúng data không (timestamp + nonce + body)

### Sync fails với "IP not allowed"
- Check IP Whitelist settings
- Thêm Web A's IP vào whitelist hoặc để trống whitelist

### No logs
- Check "Enable Sync Logging" setting
- Check file permissions cho log directory
