# Corp Feedback (Lab)

Plugin WordPress mô phỏng hệ thống góp ý nội bộ, dùng để thực hành **Stored XSS** và cách xử lý.

- **Frontend:** shortcode `[corp_feedback_form]` hiện form gửi góp ý và 100 góp ý gần nhất. Nội dung được lưu và in ra nguyên văn, **cố ý có lỗ hổng**.
- **Trang quản trị:** menu *Corp Feedback* để xem, sửa, sanitize (`wp_kses_post`) hoặc xoá góp ý.
- **Quyền:** `manage_corp_feedback`, cấp cho Administrator và vai trò `hr_manager` do plugin tạo.

## Cài đặt

1. Chép `corp-feedback-admin.php` vào `wp-content/plugins/corp-feedback-admin/`.
2. Kích hoạt **Corp Feedback (Lab) - Admin Manager** trong *Plugins*. Plugin tự tạo bảng `<prefix>corp_feedback`.
3. Thêm `[corp_feedback_form]` vào một trang.

Khi tắt plugin, vai trò `hr_manager` bị gỡ nhưng dữ liệu vẫn được giữ.

> Chỉ cài trên WordPress của môi trường lab, không dùng trên site thật.
