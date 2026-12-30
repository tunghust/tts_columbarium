# Plugin WordPress Nhà Chờ Phục Sinh

Đưa nội dung của `docs/` lên trang WordPress của giáo xứ, thêm phần lưu lượt tưởng nhớ và nhận yêu cầu cập nhật thông tin để quản trị viên duyệt.

- `nha-cho-phuc-sinh/`: mã nguồn plugin
- `build-zip.ps1`: chép dữ liệu từ `docs/data.js` vào plugin rồi đóng gói thành `dist/nha-cho-phuc-sinh.zip`

```powershell
powershell -ExecutionPolicy Bypass -File wordpress\build-zip.ps1
```

`data/seed.json` chỉ dùng khi bật plugin lần đầu, lúc danh sách còn trống. Các lần sau, nhập `docs/data.js` trong màn hình quản trị **Nhà Chờ Phục Sinh → Nhập từ Excel**; những chỗ đã sửa trên web không bị ghi đè.

Yêu cầu cập nhật và số liên lạc của người gửi chỉ nằm trong cơ sở dữ liệu của WordPress, không đưa vào repo này.
