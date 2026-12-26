# Hợp đồng Route & API cây thư mục — `DOC-MF-01`

> Phạm vi: Tuần 1 — đặc tả thiết kế (chưa cài đặt route trong code).
> Giữ nguyên không ghi đè route thực hành hiện có: `GET /modules/documents/examples` (đăng ký bởi `ExampleRoutes::register('Documents', 'documents')` trong [Routes/web.php](../Routes/web.php)).

---

## 1. Quy ước chung

- **Middleware bắt buộc:**
  - Scanner lõi [app/Providers/ModuleServiceProvider.php](../../../app/Providers/ModuleServiceProvider.php) tự bọc `['web', 'module.active:Documents']` cho `Modules/Documents/Routes/web.php` (trả `404` khi module tắt).
  - Mọi route nghiệp vụ phải khai báo thêm `['auth', 'can:access Documents']` + kiểm tra ACL cấp bản ghi trong service (không dựa vào việc ẩn nút UI).
  - Nếu Tuần 2 tách `Routes/api.php`, `Modules\Documents\Providers\ModuleServiceProvider` phải tự load kèm `['api', 'auth:sanctum', 'module.active:Documents', 'can:access Documents']`.
- **Kiểm tra ID:** mọi `{folder}` / `{document}` phải qua `Str::isUuid(...)`; sai định dạng trả `404` trước khi truy vấn DB.
- **Header/field chống trùng:** mọi request ghi chấp nhận `idempotency_key` (UUID v4) trong body (hoặc header `Idempotency-Key`, ưu tiên body nếu đồng nhất; lệch giữa hai nơi trả `422`).
- **Định dạng thời gian:** ISO 8601 UTC (`Z`), giao diện quy đổi theo múi giờ doanh nghiệp.
- **Cấu trúc lỗi chuẩn (JSON):**
  ```json
  {
    "error": {
      "code": "CYCLE_DETECTED",
      "message": "Không thể di chuyển thư mục vào chính nó hoặc thư mục con.",
      "next_action": "Chọn thư mục đích nằm ngoài nhánh con hiện tại và thử xem trước lại.",
      "details": {}
    }
  }
  ```

### Bảng mã lỗi nghiệp vụ
| HTTP | `error.code` | Khi nào trả |
| --- | --- | --- |
| `401` | `UNAUTHENTICATED` | Chưa đăng nhập |
| `403` | `FORBIDDEN` | Đã thấy tài nguyên nhưng thiếu quyền thực hiện (`move`, `manage`, `override_acl`) |
| `404` | `NOT_FOUND` | Module bị tắt, UUID sai định dạng, tài nguyên không tồn tại hoặc ngoài quyền đọc (chống dò ID) |
| `409` | `STALE_REVISION` | `expected_revision` gửi lên khác `revision` hiện tại |
| `409` | `IDEMPOTENCY_CONFLICT` | Cùng `idempotency_key` nhưng `request_hash` khác |
| `409` | `ACL_CONFIRMATION_REQUIRED` | Move làm thay đổi quyền nhạy cảm mà thiếu `confirm_acl_change: true` hoặc `reason` |
| `422` | `INVALID_NAME` | Tên rỗng, > `max_name_length`, chứa `/`, `\`, điều khiển, `.` hoặc `..` |
| `422` | `NAME_CONFLICT` | Trùng `normalized_name` trong cùng thư mục cha đang hoạt động |
| `422` | `CANNOT_MOVE_INTO_SELF` | `target_parent_id === folder.id` |
| `422` | `CYCLE_DETECTED` | `target_parent_id` là hậu duệ của `folder.id` |
| `422` | `MAX_DEPTH_EXCEEDED` | Tạo hoặc move làm vượt `max_depth` |
| `422` | `INVALID_STATUS` | Nguồn hoặc đích đang `archived` / `trashed` |
| `422` | `SCOPE_MISMATCH` | Di chuyển xuyên `scope_key` (chưa hỗ trợ) |

---

## 2. Danh sách endpoints cây thư mục (Tuần 2–3)

| Method | Đường dẫn (dưới `/modules/documents`) | Tên route | Quyền bổ sung ngoài `access Documents` | Ghi chú |
| --- | --- | --- | --- | --- |
| `GET` | `/tree` | `modules.documents.tree.index` | ACL đọc theo từng root | Giao diện chính quản lý cây (Blade) |
| `GET` | `/folders/{folder}/children` | `modules.documents.folders.children` | ACL đọc `folder` (hỗ trợ `folder=root` để lấy các root được phép xem) | Lazy load thư mục con + breadcrumb đã lọc ACL |
| `POST` | `/folders` | `modules.documents.folders.store` | `documents.folder.create_root` (nếu root) hoặc ACL `create_child` ở cha | Tạo thư mục mới |
| `PATCH` | `/folders/{folder}` | `modules.documents.folders.update` | ACL `manage` (`override_acl` nếu đổi `inherit_acl`) | Đổi tên / cập nhật `doc_type_hint` / `inherit_acl` |
| `POST` | `/folders/{folder}/move-preview` | `modules.documents.folders.move_preview` | ACL `move_out` nguồn & `move_in` đích | Không ghi DB; xem trước đường dẫn, lỗi & diff ACL |
| `POST` | `/folders/{folder}/move` | `modules.documents.folders.move` | ACL `move_out` nguồn, `move_in` đích (+ `override_acl` nếu nhạy cảm) | Thực thi di chuyển nguyên tử |
| `POST` | `/items/{document}/move-preview` | `modules.documents.items.move_preview` | ACL `move_out` tài liệu & `move_in` đích | Xem trước di chuyển tài liệu |
| `POST` | `/items/{document}/move` | `modules.documents.items.move` | ACL `move_out` tài liệu & `move_in` đích (+ `override_acl` nếu nhạy cảm) | Di chuyển tài liệu |
| `GET` | `/folders/{folder}/events` | `modules.documents.folders.events` | ACL `manage` / `audit` trên folder | Xem lịch sử tạo/đổi tên/di chuyển |

---

## 3. Hợp đồng JSON chi tiết

### 3.1. `GET /modules/documents/folders/{folder}/children`
- Query: `status=active` (mặc định `active`), `cursor`, `limit` (mặc định `50`, tối đa `100`).
- Response `200`:
```json
{
  "folder": {
    "id": "6f6d4c20-0f7a-4b4e-9d1a-0f1234567890",
    "name": "Năm 2026",
    "parent_id": "2c1b0a90-0f7a-4b4e-9d1a-0f1234567891",
    "depth": 1,
    "status": "active",
    "inherit_acl": true,
    "doc_type_hint": null,
    "revision": 3,
    "tree_version": 5
  },
  "breadcrumbs": [
    { "id": "2c1b0a90-0f7a-4b4e-9d1a-0f1234567891", "name": "Kế toán" },
    { "id": "6f6d4c20-0f7a-4b4e-9d1a-0f1234567890", "name": "Năm 2026" }
  ],
  "children": [
    {
      "id": "8a4e2d10-0f7a-4b4e-9d1a-0f1234567892",
      "name": "Quý 1",
      "has_children": false,
      "depth": 2,
      "status": "active",
      "revision": 1,
      "permissions": { "can_create_child": true, "can_manage": true, "can_move": true }
    }
  ],
  "hidden_ancestors_omitted": false,
  "next_cursor": null
}
```
> *Bảo mật `DOC-AC-04`:* không trả `child_count` chứa các thư mục con mà user không có quyền đọc; `hidden_ancestors_omitted: true` chỉ báo tồn tại tầng trên bị ẩn mà không lộ tên/ID.

### 3.2. `POST /modules/documents/folders`
- Request (whitelist — bỏ qua/từ chối `owner_id`, `status`, `depth`, `revision` nếu client gửi):
```json
{
  "parent_id": "2c1b0a90-0f7a-4b4e-9d1a-0f1234567891",
  "name": "Hóa đơn Q1",
  "doc_type_hint": "invoice",
  "inherit_acl": true,
  "idempotency_key": "d6c2c3c0-1111-4444-8888-999999999999"
}
```
- Response `201` (hoặc `200` khi replay `idempotency_key` hợp lệ): trả đối tượng `folder` + `replayed: false|true`.

### 3.3. `PATCH /modules/documents/folders/{folder}`
- Request:
```json
{
  "expected_revision": 3,
  "name": "Hóa đơn Q1 - 2026",
  "doc_type_hint": "invoice",
  "inherit_acl": true,
  "idempotency_key": "e7d3d4d1-1111-4444-8888-aaaaaaaaaaaa"
}
```
- Response `200`: trả `folder` với `revision` mới (nếu nội dung không đổi, giữ nguyên `revision` và `changed: false`).

### 3.4. `POST /modules/documents/folders/{folder}/move-preview`
- Request:
```json
{
  "target_parent_id": "9b1a1c20-0f7a-4b4e-9d1a-0f1234567899"
}
```
  (`target_parent_id: null` nghĩa là chuyển lên gốc của `scope_key`).
- Response `200`:
```json
{
  "can_move": true,
  "blocking_errors": [],
  "expected_revision": 3,
  "current_path_preview": ["Kế toán", "Năm 2026"],
  "target_path_preview": ["Tài chính", "Năm 2026"],
  "resulting_depth": 1,
  "max_subtree_depth": 2,
  "max_depth_limit": 16,
  "acl_diff": {
    "is_sensitive": true,
    "expands_access": true,
    "revokes_existing_access": false,
    "summary": "Thư mục đích có phạm vi người xem rộng hơn nguồn; cần người có thẩm quyền xác nhận và ghi lý do.",
    "requires_confirmation": true
  }
}
```
> *Không* trả danh sách email/tên người dùng mà actor hiện tại không có quyền quản lý/xem ACL. Nếu vi phạm cycle/max_depth/name_conflict, có thể trả `200` với `can_move: false` và `blocking_errors: [{code, message}]` (giúp UI hiển thị trực quan) — khi gọi `/move` thực thi vẫn luôn kiểm tra lại và trả `422`/`409`.

### 3.5. `POST /modules/documents/folders/{folder}/move`
- Request:
```json
{
  "target_parent_id": "9b1a1c20-0f7a-4b4e-9d1a-0f1234567899",
  "expected_revision": 3,
  "idempotency_key": "f8e4e5e2-1111-4444-8888-bbbbbbbbbbbb",
  "confirm_acl_change": true,
  "reason": "Chuyển hồ sơ theo cơ cấu phòng Tài chính mới (đã duyệt biên bản)."
}
```
- Response `200`:
```json
{
  "folder": {
    "id": "6f6d4c20-0f7a-4b4e-9d1a-0f1234567890",
    "parent_id": "9b1a1c20-0f7a-4b4e-9d1a-0f1234567899",
    "depth": 1,
    "revision": 4,
    "tree_version": 6
  },
  "updated_descendants_count": 3,
  "expired_ai_proposals_count": 1,
  "acl_change_confirmed": true,
  "replayed": false,
  "event_id": 1024
}
```

### 3.6. `POST /modules/documents/items/{document}/move-preview` & `/move`
Cấu trúc tương tự mục 3.4 & 3.5, thay `folder` bằng `document` (`{ "id", "folder_id", "revision" }`); không có `max_subtree_depth` hoặc `updated_descendants_count`.

### 3.7. `GET /modules/documents/folders/{folder}/events`
- Query: `cursor`, `limit` (mặc định `20`, tối đa `100`).
- Response `200`: danh sách `events[]` gồm `id`, `action`, `actor` (`id`, `name`), `before_state`, `after_state`, `reason`, `created_at` (chỉ metadata cấu trúc, không chứa nội dung tài liệu).

---

## 4. Điểm chờ API `DOC-AI-01` (dành cho Tuần 4–5, CHƯA triển khai)

| Method | Đường dẫn dự kiến | Vai trò trong `DOC-MF-06` |
| --- | --- | --- |
| `POST` | `/modules/documents/items/{document}/classify` | Tạo `doc_ai_jobs` (`idempotency_key`), chốt snapshot input/ACL/`tree_version`, dispatch queue nội bộ |
| `GET` | `/modules/documents/ai-jobs/{job}` | Poll trạng thái `queued` / `running` / `proposed` / `abstained` / `failed` / `expired` |
| `POST` | `/modules/documents/ai-proposals/{proposal}/accept` | Người dùng xác nhận di chuyển (kiểm tra lại ACL, `revision`, `tree_version`, gọi `FolderMoveService` — **không tự đổi ACL**) |
| `POST` | `/modules/documents/ai-proposals/{proposal}/reject` | Từ chối đề nghị kèm lý do, lưu lịch sử |
