# Nhà Chờ Phục Sinh – Giáo xứ Tân Thái Sơn

Trang web tĩnh giúp tìm vị trí hài cốt thân nhân, xem ngày giỗ và xem danh sách theo dãy.

Giáo xứ có hai khu: Tầng hầm và Nhà Nguyện, mỗi khu đều có các dãy A, B, C... Dữ liệu hiện tại là của Tầng hầm.

- `docs/`: trang web (GitHub Pages phục vụ thư mục này)
- `docs/data.js`: dữ liệu, được tạo tự động từ Excel, không sửa tay
- `tools/build-data.ps1`: đọc Excel và tạo `docs/data.js`
- `data/`: file Excel gốc, **không** đưa lên GitHub vì có tên những người đặt chỗ (có thể còn sống)

## Cập nhật dữ liệu

1. Sửa `data/daata.xlsx` rồi lưu lại.
2. Chạy lệnh sau trong PowerShell, tại thư mục này:

   ```powershell
   powershell -ExecutionPolicy Bypass -File tools\build-data.ps1
   ```

3. Xem `data/can-kiem-tra.csv`: danh sách các dòng thiếu hoặc có vẻ ghi sai.
4. Commit và push `docs/data.js`.

Quy tắc: chỉ những dòng có dấu ✞ (hoặc không có dấu nhưng có ngày mất) mới lên web. Dòng có dấu `>` không bao giờ lên web.

## Deploy bằng GitHub Pages

Settings → Pages → Source: *Deploy from a branch* → Branch: `main`, thư mục `/docs` → Save.

## Thắp nến, Dâng hoa, Cầu nguyện

Các lượt này chỉ lưu trong trình duyệt của từng người xem (localStorage), không gửi đi đâu và không dùng dịch vụ lưu trữ nào. Vì vậy người này không thấy lượt của người khác, và xóa dữ liệu trình duyệt thì số lần cũng mất.
