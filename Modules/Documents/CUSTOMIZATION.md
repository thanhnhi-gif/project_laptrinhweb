# Khai báo custom `Modules/Documents` — Vòng đời Lưu trữ, Thu hồi, Xóa & Khôi phục (`DOC-FR-05`)

## 1. Thông tin chung & Truy vết yêu cầu

- **Mã thay đổi / người phụ trách:** `DOC-LIFECYCLE-FR05` / Thành viên 5 (`DOC-FR-05`).
- **FR, MF, AC, RQ liên quan:** `DOC-FR-05`, `DOC-MF-05`, `DOC-AC-05`, `DOC-RQ-CORE-05`.
- **Phạm vi triển khai toàn đợt (Tuần 1–6):**
  - Tuần 1 (hiện tại): Khảo sát chính sách có dẫn nguồn và chốt thiết kế trong `Modules/Documents/CUSTOMIZATION.md`.
  - Tuần 2: `archive` và `revoke` (chặn truy cập trước, audit, idempotency, optimistic lock).
  - Tuần 3: `trash` (thùng rác), `deletion_request` (đề nghị xóa vĩnh viễn có kiểm tra `retention_hold` / tham chiếu) và `restore` (khôi phục không tự cấp lại quyền đã thu hồi).
  - Tuần 4: Job dọn index/vector Qdrant & file nền, bảng đối soát khi lỗi, giao diện người dùng và màn hình audit/tombstone.
  - Tuần 5: Kiểm thử luồng phụ thuộc (tìm kiếm, cây thư mục, preview, tải file, chia sẻ, phiên bản, RAG, trích dẫn cũ, đề xuất AI phân loại/metadata hết hiệu lực).
  - Tuần 6: Tổng hợp lỗi, kiểm thử tích hợp end-to-end và hoàn thiện minh chứng.
- **Ranh giới tuyệt đối:**
  - Code đặt trong `Modules/Documents`.
  - Không tạo bảng trùng của TV1 (`doc_folders`), TV2 (upload), TV3 (`doc_versions`), TV4 (`doc_shares`/ACL/search). Các điểm tích hợp với TV1–TV4 được định nghĩa bằng hợp đồng/interface và ghi **`pending`**.
  - Không tự sửa `Modules/AI` hoặc `app/` khi chưa nêu ảnh hưởng và chưa được Thành viên 5 / Leader duyệt.
  - Không tự đặt số ngày lưu giữ, người được xóa vĩnh viễn hay quy trình duyệt — toàn bộ đưa vào **Danh sách cần chốt G0** (Mục 9).
  - Không dùng `ENUM` hay SQL riêng một hệ quản trị; không sửa migration cũ.

---

## 2. Khảo sát chính sách lưu trữ / xóa & Dẫn nguồn

| Nguồn tham khảo | Phiên bản / URL / Bằng chứng | Hành vi được dẫn chứng | Phần kế thừa vào ERP.Core | Phần KHÔNG tự đặt (đưa vào G0) |
| --- | --- | --- | --- | --- |
| **Odoo 18 Documents** | [Odoo 18: Documents](https://www.odoo.com/documentation/18.0/applications/productivity/documents.html) (đã kiểm chứng commit `e5907f140835a081568eaf09e432d5ac4da7cae1` trong [REFERENCE_SOURCES.md](../../REFERENCE_SOURCES.md)) | Tài liệu không bị xóa mất ngay mà chuyển vào **Trash (Thùng rác)** (`Move to trash`) trước khi xóa vĩnh viễn theo cấu hình `Deletion delay (days)`. Khi bản ghi nghiệp vụ liên kết bị xóa (File Centralization), file đính kèm chuyển vào thùng rác. | Tách bước **đưa vào thùng rác (`trashed`)** và bước **xóa vĩnh viễn (`purged`)**; hỗ trợ khôi phục khi còn trong thùng rác. | Số ngày `Deletion delay (days)` (Odoo mặc định 30 ngày, nhưng ERP.Core **không tự đặt**, chờ G0 chốt). |
| **Microsoft SharePoint / Purview Retention** | [SharePoint Recycle Bin & Purview Retention](https://learn.microsoft.com/en-us/purview/retention) | Tách biệt **Recycle Bin (Thùng rác)** với **Retention Policy / Hold**: tài liệu đang chịu ràng buộc lưu giữ (`Preservation Hold`) không bị mất chứng cứ dù người dùng xóa khỏi thùng rác; khôi phục cần đúng quyền và đúng chính sách. | Cơ chế **`retention_hold`** chặn xóa vĩnh viễn khi còn ràng buộc lưu giữ hoặc đang bị tham chiếu nghiệp vụ; kiểm tra chính sách trước khi cho `restore`. | Thời hạn lưu giữ tối thiểu theo từng loại tài liệu, ai được đặt/gỡ `retention_hold`, quy trình duyệt xóa 1 bước hay 2 bước. |
| **ERP.Core — Requirements & AI hiện hữu** | [Modules/Documents/REQUIREMENTS.md](REQUIREMENTS.md), [Modules/AI/Http/Controllers/CollectionController.php](../AI/Http/Controllers/CollectionController.php), [Modules/AI/Jobs/IndexDocument.php](../AI/Jobs/IndexDocument.php), [Modules/AI/Services/Retriever.php](../AI/Services/Retriever.php) | `CollectionController::destroy` hiện đang xóa cứng ngay và `@unlink` file; `Retriever` chỉ kiểm tra `current_version_id` mà chưa kiểm tra trạng thái vòng đời; `IndexDocument` chỉ kiểm tra bản ghi tồn tại chứ chưa kiểm tra trạng thái thu hồi. | Phải **chặn truy cập trước, dọn index sau**; job retry không làm sống lại tài liệu; link trích dẫn cũ phải hiện rõ tài liệu không còn hiệu lực (`tombstone`). | Cơ chế đồng bộ/chuyển đổi dữ liệu `ai_documents` sang `doc_documents` (cần chốt cùng Leader và thành viên phụ trách `Modules/AI`). |

---

## 3. Sơ đồ trạng thái vòng đời tài liệu (`lifecycle_status`)

```mermaid
stateDiagram-v2
    [*] --> active : Tạo mới / Đồng bộ từ TV1-TV4

    active --> archived : archive (Lưu trữ)
    archived --> active : unarchive (Bỏ lưu trữ - đúng quyền)

    active --> revoked : revoke (Thu hồi hiệu lực & quyền)
    archived --> revoked : revoke (Thu hồi hiệu lực & quyền)

    active --> trashed : trash (Chuyển thùng rác)
    archived --> trashed : trash (Chuyển thùng rác)
    revoked --> trashed : trash (Chuyển thùng rác)

    trashed --> active : restore (Khôi phục - KHÔNG cấp lại quyền đã thu hồi)
    trashed --> revoked : restore_to_revoked (Nếu trước đó từng bị revoke - tùy G0)

    trashed --> deletion_requested : request_deletion (Đề nghị xóa vĩnh viễn)
    deletion_requested --> trashed : reject_deletion / cancel_deletion
    deletion_requested --> purged : approve_and_purge (Không còn hold/tham chiếu)

    purged --> [*] : Tombstone giữ lại để giải thích trích dẫn cũ
```

> **Lưu ý:**
> - `purged` là trạng thái kết thúc của nội dung file & index, nhưng **bản ghi tombstone + audit bất biến vẫn được giữ lại** để phục vụ Quy tắc 7 (audit) và Quy tắc 8 (link nguồn/trích dẫn cũ hiển thị rõ tài liệu không còn hiệu lực).
> - Chuyển `revoked -> active` trực tiếp bị **cấm** (phải đi qua quy trình `restore` có kiểm soát hoặc chờ chốt G0 tại `G0-DOC-05-08`).

---

## 4. Bảng chuyển trạng thái hợp lệ

| Trạng thái nguồn | Thao tác (`action`) | Trạng thái đích | Điều kiện tiên quyết (Server-side) | Hiệu ứng phụ bắt buộc (Atomic + Async) |
| --- | --- | --- | --- | --- |
| `active` | `archive` | `archived` | Có quyền `archive`; `expected_row_version` khớp; có `Idempotency-Key`. | Chặn chỉnh sửa/chia sẻ mới; giữ lịch sử đọc theo chính sách; vô hiệu đề xuất AI pending; ghi audit. |
| `archived` | `unarchive` | `active` | Có quyền `unarchive`; `expected_row_version` khớp; không ở trạng thái `revoked`/`trashed`. | Mở lại trạng thái `active`; không tự cấp thêm quyền mới; ghi audit. |
| `active` / `archived` | `revoke` | `revoked` | Có quyền `revoke`; bắt buộc `reason` (nếu cấu hình G0 yêu cầu); `expected_row_version` khớp. | **Trong transaction:** đặt `revoked`, đánh dấu thu hồi toàn bộ chia sẻ/link ngoài (qua hợp đồng TV4), tăng `access_epoch`, vô hiệu đề xuất AI (DOC-FR-06/07), tạo `tombstone` giải thích lý do. **Sau commit:** dispatch job dọn vector/graph/cache. |
| `active` / `archived` / `revoked` | `trash` | `trashed` | Có quyền `trash`; không bị khóa bởi thao tác xóa đang xử lý; `expected_row_version` khớp. | **Trong transaction:** chặn mọi truy cập đọc/tải/tìm kiếm/RAG ngay lập tức, tính `eligible_purge_at` (chỉ khi `G0` đã chốt số ngày, mặc định `null`), vô hiệu đề xuất AI, ghi audit. **Sau commit:** dispatch job dọn index tìm kiếm & Qdrant (giữ file vật lý để có thể `restore`). |
| `trashed` | `restore` | `active` (hoặc `revoked` tùy G0) | Có quyền `restore`; chính sách cho phép (chưa quá hạn nếu có); không đang `purging`/`purged`; `expected_row_version` khớp. | Khôi phục bản ghi về `active` (hoặc `revoked` nếu trước khi vào thùng rác đã `revoked` — Quy tắc 5); **KHÔNG tự động cấp lại các share/token đã bị thu hồi**; ghi audit; nếu trước đó đã dọn index thì dispatch re-index có kiểm tra `lifecycle_status`. |
| `trashed` | `request_deletion` | `deletion_requested` | Có quyền `request_deletion`; **không có `retention_hold` đang hiệu lực**; **không còn tham chiếu bắt buộc giữ** (Sign/Project/Employees...); `expected_row_version` khớp. | Tạo bản ghi `doc_deletion_requests` (`pending_approval`), khóa không cho `restore` trực tiếp khi chưa hủy đề nghị xóa; ghi audit. |
| `deletion_requested` | `reject_deletion` / `cancel_deletion` | `trashed` | Người duyệt từ chối hoặc người đề nghị hủy; `expected_row_version` khớp. | Đóng `doc_deletion_requests` (`rejected`/`cancelled`) kèm lý do; đưa về `trashed`; ghi audit. |
| `deletion_requested` | `approve_and_purge` | `purged` | Có quyền `purge_approve`; người duyệt hợp lệ (theo G0: 1 bước hoặc khác người đề nghị); re-check **không có `retention_hold` và không còn tham chiếu** tại thời điểm khóa `lockForUpdate()`. | **Trong transaction:** đổi trạng thái `purged`, tạo/cập nhật `doc_tombstones`, ghi `doc_index_cleanup_jobs` (outbox đối soát Qdrant + search + file vật lý), ghi audit. **Sau commit:** dispatch job xóa file vật lý + vector + graph; lỗi được ghi vào bảng đối soát để retry/xử lý tay, **không bao giờ** mở lại trạng thái `active`. |

---

## 5. Ma trận quyền (Server-side & Cấp bản ghi)

Mọi endpoint, URL trực tiếp (preview/download/source) và job nền đều phải kiểm tra:
1. Module `Documents` đang bật (`module.active:Documents`).
2. User đã đăng nhập và có quyền nền `access Documents`.
3. Quyền thao tác + quyền cấp bản ghi (Row ACL: `owner_id` hoặc quyền được giao trên thư mục/tài liệu từ TV4).

| Vai trò / Tác nhân | Xem hồ sơ vòng đời & Audit | `archive` / `unarchive` | `revoke` | `trash` | `restore` | `request_deletion` | `approve_and_purge` | Đặt / Gỡ `retention_hold` |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| **Người đọc (Reader)** | ❌ *(hoặc chỉ xem tombstone khi mở link cũ)* | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ | ❌ |
| **Người đóng góp (Contributor)** | Chỉ bản ghi mình tạo *(chờ G0)* | ❌ *(hoặc theo ACL TV4 - chờ G0)* | ❌ | ❌ *(hoặc chỉ nháp của mình - chờ G0)* | ❌ | ❌ | ❌ | ❌ |
| **Chủ tài liệu / Quản lý thư mục** | ✅ (trong phạm vi sở hữu/quản lý) | ✅ (`documents.archive`, `documents.unarchive`) | ✅ (`documents.revoke`) | ✅ (`documents.trash`) | ✅ (`documents.restore`) | ✅ (`documents.delete.request`) | ❌ *(chờ G0-DOC-05-03)* | ❌ *(chờ G0-DOC-05-04)* |
| **Người duyệt xóa / Quản trị lưu giữ (Retention Officer)** | ✅ (`documents.audit.view`) | Theo phân công | ✅ (`documents.revoke`) | Theo phân công | Theo phân công | ✅ | ✅ (`documents.purge.approve`) | ✅ (`documents.hold.manage`) |
| **Super Admin (`Gate::before`)** | Theo lõi | Theo G0-DOC-05-05 | Theo G0-DOC-05-05 | Theo G0-DOC-05-05 | Theo G0-DOC-05-05 | Theo G0-DOC-05-05 | **KHÔNG tự động vượt qua `retention_hold`** | Theo G0-DOC-05-05 |

> **Nguyên tắc chống lách quyền (Quy tắc 1):**
> - Không tin `owner_id`, `status` hoặc `user_id` gửi từ client.
> - Đổi ID trên URL (`/modules/documents/lifecycle/{id}/...`) phải kiểm tra Row ACL trước khi trả dữ liệu hoặc cho phép chuyển trạng thái; nếu không có quyền trả `403` (hoặc `404` nếu chính sách ẩn tồn tại — chốt ở G0).
> - Khi **module `Documents` bị tắt**, middleware `module.active:Documents` chặn toàn bộ route với `404`, và job nền kiểm tra trạng thái module trước khi công bố kết quả.

---

## 6. Thiết kế Schema dữ liệu (thuộc `Modules/Documents`)

**Quy tắc khả chuyển (Quy tắc 9):**
- Toàn bộ bảng dùng tiền tố `doc_`, khóa chính `uuid` hoặc `bigIncrements`, cột trạng thái dùng `string(40)` (tuyệt đối **không dùng `ENUM`**), không dùng SQL đặc thù của MySQL/PostgreSQL/SQL Server, tên index/FK ngắn gọn (< 64 ký tự), dùng `restrictOnDelete()`.
- **Không sửa migration cũ**; **không tạo trùng** `doc_documents`, `doc_versions`, `doc_folders`, `doc_shares`.

| Bảng | Mục đích | Các cột chính | Khóa / Index / Ràng buộc |
| --- | --- | --- | --- |
| `doc_lifecycle_records` | Trạng thái vòng đời của từng tài liệu (neo theo `document_id` từ TV1–TV4) | `document_id` (PK, string/uuid 36), `owner_id` (FK `users.id`), `lifecycle_status` (`active`/`archived`/`revoked`/`trashed`/`deletion_requested`/`purged`), `previous_status` (nullable), `row_version` (unsignedBigInteger, default 1), `access_epoch` (unsignedBigInteger, default 1), `revoked_at`, `trashed_at`, `eligible_purge_at` (nullable), `purged_at`, `status_reason` (nullable), `updated_by` (nullable FK `users.id`), `timestamps` | PK(`document_id`), Index(`lifecycle_status`, `eligible_purge_at`), Index(`owner_id`) |
| `doc_retention_policies` | Cấu hình chính sách lưu giữ (bảng rỗng / `is_active = false` cho tới khi chốt G0) | `id`, `code` (unique), `name`, `document_type` (nullable), `trash_retention_days` (nullable unsignedInteger), `min_retention_days` (nullable unsignedInteger), `require_two_step_purge` (boolean, default `true`), `is_active` (boolean, default `false`), `timestamps` | Unique(`code`), Index(`document_type`, `is_active`) |
| `doc_retention_holds` | Khóa lưu giữ pháp lý / nghiệp vụ chặn xóa vĩnh viễn | `id`, `document_id` (string 36), `hold_type` (string 40: `legal`/`audit`/`contract`/`other`), `reason` (text), `placed_by` (FK `users.id`), `placed_at`, `released_by` (nullable FK `users.id`), `released_at` (nullable), `release_reason` (nullable), `is_active` (boolean, default `true`), `timestamps` | Index(`document_id`, `is_active`) |
| `doc_deletion_requests` | Hồ sơ đề nghị xóa vĩnh viễn & phê duyệt | `id`, `document_id` (string 36), `requested_by` (FK `users.id`), `request_reason` (text), `status` (`pending`/`approved`/`rejected`/`cancelled`/`purged`), `reviewed_by` (nullable FK `users.id`), `reviewed_at` (nullable), `review_note` (nullable), `timestamps` | Index(`document_id`, `status`), Index(`status`) |
| `doc_lifecycle_audits` | Nhật ký bất biến (append-only, chặn update/delete ở tầng Model) | `id`, `document_id` (string 36), `actor_id` (nullable FK `users.id`), `action` (string 40), `from_status` (string 40, nullable), `to_status` (string 40), `reason` (text, nullable), `row_version_before`, `row_version_after`, `request_ip` (string 45, nullable), `idempotency_key` (string 64, nullable), `metadata_json` (json, nullable), `created_at` | Index(`document_id`, `created_at`), Index(`actor_id`, `created_at`). Không cascade delete. |
| `doc_index_cleanup_jobs` | Bảng outbox đối soát dọn Qdrant, Search Index, Graph & File vật lý | `id`, `document_id` (string 36), `target_type` (`qdrant`/`search`/`graph`/`file`), `target_ref` (string 255), `status` (`pending`/`completed`/`failed`), `attempts` (unsignedInteger, default 0), `last_error` (text, nullable), `completed_at` (nullable), `timestamps` | Index(`document_id`, `status`), Index(`target_type`, `status`) |
| `doc_tombstones` | Lưu thông tin tối thiểu khi tài liệu bị thu hồi/xóa để giải thích link nguồn/trích dẫn cũ | `document_id` (PK, string 36), `display_title` (string 255, nullable tùy G0), `final_status` (`revoked`/`trashed`/`purged`), `reason_summary` (string 500, nullable), `effective_at` (timestamp), `actor_id` (nullable FK `users.id`), `timestamps` | PK(`document_id`), Index(`final_status`) |
| `doc_idempotency_keys` | Chống thực thi trùng khi gửi lặp request | `id`, `actor_id` (FK `users.id`), `scope` (string 60), `idempotency_key` (string 64), `request_hash` (string 64), `response_status` (unsignedSmallInteger), `response_payload` (json, nullable), `created_at` | Unique(`actor_id`, `scope`, `idempotency_key`, tên ngắn `doc_idem_actor_scope_key_uq`) |

---

## 7. Thiết kế Route (dưới `/modules/documents/lifecycle`)

Tất cả route nằm trong `Modules/Documents/Routes/web.php`, được scanner lõi bọc `web` + `module.active:Documents`, và route group bọc `auth`, `can:access Documents`, middleware bảo mật response (`Cache-Control: private, no-store`, `X-Content-Type-Options: nosniff`).

| Method | URI | Tên route | Chức năng | Request bắt buộc (ngoài CSRF) | Mã lỗi chuẩn |
| --- | --- | --- | --- | --- | --- |
| `GET` | `/modules/documents/lifecycle` | `modules.documents.lifecycle.index` | Danh sách tài liệu theo trạng thái vòng đời (lọc theo quyền) | Query filter `status`, `q` | `403`, `404` (khi module tắt) |
| `GET` | `/modules/documents/lifecycle/{document}` | `modules.documents.lifecycle.show` | Chi tiết trạng thái vòng đời, hold, đề nghị xóa, đối soát dọn index | — | `403`, `404` |
| `POST` | `/modules/documents/lifecycle/{document}/archive` | `modules.documents.lifecycle.archive` | Lưu trữ (`active -> archived`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/unarchive` | `modules.documents.lifecycle.unarchive` | Bỏ lưu trữ (`archived -> active`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/revoke` | `modules.documents.lifecycle.revoke` | Thu hồi (`active/archived -> revoked`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/trash` | `modules.documents.lifecycle.trash` | Đưa vào thùng rác (`-> trashed`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/restore` | `modules.documents.lifecycle.restore` | Khôi phục từ thùng rác (`trashed -> active/revoked`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/deletion-requests` | `modules.documents.lifecycle.deletion.request` | Đề nghị xóa vĩnh viễn (`trashed -> deletion_requested`) | `expected_row_version`, `idempotency_key`, `reason` | `403`, `404`, `409` (còn hold/tham chiếu), `422` |
| `POST` | `/modules/documents/lifecycle/{document}/deletion-requests/{requestId}/approve` | `modules.documents.lifecycle.deletion.approve` | Duyệt & xóa vĩnh viễn (`deletion_requested -> purged`) | `expected_row_version`, `idempotency_key`, `review_note` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/deletion-requests/{requestId}/reject` | `modules.documents.lifecycle.deletion.reject` | Từ chối / hủy đề nghị xóa (`deletion_requested -> trashed`) | `expected_row_version`, `idempotency_key`, `review_note` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/holds` | `modules.documents.lifecycle.holds.store` | Đặt `retention_hold` | `hold_type`, `reason`, `idempotency_key` | `403`, `404`, `409`, `422` |
| `POST` | `/modules/documents/lifecycle/{document}/holds/{holdId}/release` | `modules.documents.lifecycle.holds.release` | Gỡ `retention_hold` | `release_reason`, `idempotency_key` | `403`, `404`, `409`, `422` |
| `GET` | `/modules/documents/lifecycle/{document}/history` | `modules.documents.lifecycle.history` | Xem lịch sử audit bất biến | — | `403`, `404` |
| `GET` | `/modules/documents/lifecycle/{document}/status-notice` | `modules.documents.lifecycle.notice` | Trang giải thích trạng thái cho link nguồn/trích dẫn cũ (`revoked`/`trashed`/`purged`) | — | `404` |

---

## 8. Hợp đồng tích hợp với TV1–TV4 & Các phân hệ liên quan

Mọi điểm phụ thuộc chưa có code từ thành viên khác hoặc module khác đều ghi **`pending`** và định nghĩa bằng interface trong `Modules/Documents/Contracts/`.

| Bên liên quan | Trạng thái | Hợp đồng dữ liệu / Interface đề xuất | Trách nhiệm của TV5 (`DOC-FR-05`) | Trách nhiệm của bên đối tác |
| --- | :---: | --- | --- | --- |
| **TV1 — Cây thư mục** (`DOC-FR-01`) | `pending` | `FolderReferenceContract::isDocumentVisibleInTree(string $docId)` | Cung cấp scope lọc `lifecycle_status = 'active'` (và tùy chọn xem `archived`), loại bỏ `revoked`/`trashed`/`purged` khỏi cây thư mục thường. | Gọi contract/scope của TV5 khi render cây thư mục; không cho di chuyển tài liệu `revoked`/`trashed`/`purged`. |
| **TV2 — Upload & Parse** (`DOC-FR-02`) | `pending` | `DocumentStorageCleanupContract::deleteFilesForDocument(string $docId)` | Khi `purged`, tạo outbox `doc_index_cleanup_jobs` (`target_type = 'file'`) và ghi nhận thành công/thất bại. | Cung cấp danh sách đường dẫn file gốc/Markdown và xử lý xóa file an toàn (không nuốt lỗi `@unlink`). |
| **TV3 — Phiên bản** (`DOC-FR-03`) | `pending` | `VersionLifecycleGuardContract::canAcceptNewVersion(string $docId)` & `isDocumentActiveForIndexing(string $docId, int $expectedEpoch)` | Khi `archived`/`revoked`/`trashed`/`purged`, chặn tạo phiên bản mới; tăng `access_epoch` để job parse/index cũ tự hủy trước khi commit. | Kiểm tra `isDocumentActiveForIndexing` trong transaction trước khi cập nhật `current_version_id` hoặc đặt `ready`. |
| **TV4 — ACL, Chia sẻ & Tìm kiếm** (`DOC-FR-04`) | `pending` | `AccessRevocationContract::revokeAllShares(string $docId, string $reason)` & `SearchIndexCleanupContract::removeDocument(string $docId)` | Khi `revoke`/`trash`, gọi thu hồi toàn bộ chia sẻ/link ngoài **trong cùng transaction** trước khi dọn search index. | Lọc `lifecycle_status = 'active'` ở mọi query tìm kiếm/preview/download; vô hiệu cache theo `access_epoch`. |
| **AI (`Modules/AI`)** | `pending` *(cần báo ảnh hưởng trước khi sửa `Modules/AI`)* | `AiDocumentLifecycleBridge`: kiểm tra `lifecycle_status` trong `Retriever`, `IndexDocument`, `ExtractGraph`, `CollectionController::source/download`; chuyển `CollectionController::destroy` sang luồng vòng đời; job `DeleteVectors` ghi kết quả vào `doc_index_cleanup_jobs`. | Cung cấp trạng thái vòng đời & `doc_tombstones` để trang `source`/trích dẫn cũ hiển thị rõ tài liệu không còn hiệu lực. | *(Chờ duyệt sửa `Modules/AI`)*: `Retriever` lọc theo trạng thái `active`; `IndexDocument` kiểm tra trạng thái trước khi upsert/ready; `source()` hiển thị notice từ `doc_tombstones`. |
| **AI phân loại & Metadata (`DOC-FR-06/07`)** | `pending` | `AiSuggestionInvalidationContract::expirePendingSuggestions(string $docId)` | Khi chuyển sang `archived`/`revoked`/`trashed`/`purged`, phát sự kiện/gọi contract làm hết hiệu lực các đề xuất phân loại/metadata cũ. | Kiểm tra `lifecycle_status === 'active'` và `access_epoch` trước khi cho phép user chấp nhận đề xuất AI. |
| **Sign / Project / Employees / Discuss** | `pending` | `ExternalReferenceCheckContract::hasBlockingReferences(string $docId): array` | Trước khi `request_deletion` và `approve_and_purge`, gọi kiểm tra tham chiếu; nếu còn tham chiếu theo chính sách thì chặn xóa vĩnh viễn (`409`). | Trả về danh sách hồ sơ đang tham chiếu (hợp đồng đang ký, chứng từ dự án, hồ sơ nhân sự...) hoặc đánh dấu link cũ hết hiệu lực qua `doc_tombstones`. |

---

## 9. Danh sách các điểm cần chốt G0 (KHÔNG tự đặt)

| Mã G0 | Nội dung cần chủ nghiệp vụ / Leader chốt | Trạng thái | Giá trị tạm trong code (trước khi chốt) |
| --- | --- | :---: | --- |
| `G0-DOC-05-01` | Số ngày lưu giữ trong thùng rác (`trash_retention_days`) trước khi đủ điều kiện xóa vĩnh viễn. | Chưa chốt | `null` (không tự động đặt số ngày, không tự xóa). |
| `G0-DOC-05-02` | Thời hạn lưu giữ tối thiểu (`min_retention_days`) theo từng loại tài liệu (hợp đồng, hóa đơn, nội bộ...). | Chưa chốt | `null`, `doc_retention_policies.is_active = false`. |
| `G0-DOC-05-03` | Ai được phép **đề nghị xóa** và ai được phép **duyệt xóa vĩnh viễn** (quy trình 1 bước hay 2 bước tách người đề nghị & người duyệt). | Chưa chốt | Yêu cầu 2 bước (`require_two_step_purge = true`) và tách permission `documents.delete.request` / `documents.purge.approve`. |
| `G0-DOC-05-04` | Ai có quyền đặt và gỡ `retention_hold` (Retention Officer / Pháp chế / Admin). | Chưa chốt | Tách riêng permission `documents.hold.manage` (không tự gán cho ai). |
| `G0-DOC-05-05` | Phạm vi `Super Admin` (`Gate::before`): có được phép vượt qua `retention_hold` hay không. | Chưa chốt | Mặc định **chặn** vượt qua `retention_hold`. |
| `G0-DOC-05-06` | Vai trò nào được phép `archive`, `unarchive`, `revoke`, `trash`, `restore` ngoài chủ sở hữu (`owner_id`). | Chưa chốt | Chỉ `owner_id` hoặc user có permission tường minh tương ứng. |
| `G0-DOC-05-07` | Bắt buộc nhập `reason` cho những thao tác nào (`revoke`, `trash`, `request_deletion`, `restore`...). | Chưa chốt | Khuyến nghị bắt buộc với `revoke`, `request_deletion`, `approve_and_purge`, `hold`. |
| `G0-DOC-05-08` | Chính sách **khôi phục (`restore`)** khi tài liệu trước đó đã bị `revoke` hoặc đã quá hạn thùng rác: cho về `revoked` hay `active`, ai được khôi phục? | Chưa chốt | Nếu từng bị `revoke`, khôi phục về `revoked` (không tự cấp lại quyền đã thu hồi — Quy tắc 5). |
| `G0-DOC-05-09` | Thông tin được phép hiển thị trên trang `tombstone` (link nguồn/trích dẫn cũ): có hiện tên tài liệu cũ hay chỉ hiện "Tài liệu không còn hiệu lực" + lý do? | Chưa chốt | Ẩn nội dung/file, chỉ hiện trạng thái hết hiệu lực và lý do tóm tắt an toàn. |
| `G0-DOC-05-10` | Danh sách phân hệ tham chiếu bắt buộc chặn xóa vĩnh viễn (`Sign` đang ký, `Project`, `Employees`, `Discuss`...). | Chưa chốt | Chặn nếu có bất kỳ tham chiếu nào trả về từ `ExternalReferenceCheckContract`. |

---

## 10. Kế hoạch kiểm thử tối thiểu (Tuần 2–6)

10 kịch bản bắt buộc phải chạy thật (không dùng mock để báo đạt end-to-end):
1. **Không quyền:** User không có permission / không phải `owner_id` gọi trực tiếp mọi endpoint → `403`.
2. **Đổi ID trên URL:** User A đổi `{document}` sang tài liệu của User B trên URL `show/archive/revoke/trash/restore/history` → `403` (hoặc `404`), không lộ dữ liệu.
3. **Hai người thao tác cùng lúc:** Hai request gửi cùng `expected_row_version` → 1 request thành công, request còn lại nhận `409 Conflict`, không ghi đè.
4. **Revoke khi đang index:** `IndexDocument` đang chạy, user thực hiện `revoke` → job index kiểm tra lại trạng thái/`access_epoch` và hủy bỏ, tài liệu không lên `ready` và không vào RAG.
5. **Qdrant tắt:** Tắt Qdrant khi `revoke`/`trash`/`purge` → truy cập SQL/RAG/download vẫn bị chặn ngay lập tức; `doc_index_cleanup_jobs` ghi nhận trạng thái `failed` để đối soát và retry sau.
6. **Xóa file lỗi:** File vật lý không xóa được (permission/lock) khi `purge` → DB giữ trạng thái `purged` + outbox `file` ở trạng thái `failed` để đối soát, không mở lại tài liệu.
7. **Job retry:** `IndexDocument` / `ExtractGraph` retry sau khi tài liệu đã `revoked`/`trashed`/`purged` → kiểm tra trạng thái vòng đời và dừng ngay, không hồi sinh tài liệu.
8. **Restore sau revoke:** Tài liệu bị `revoke` (thu hồi share/link) rồi `trash` → `restore` không tự cấp lại các share/quyền đã thu hồi.
9. **Xóa khi còn ràng buộc:** Tài liệu đang có `retention_hold` hoặc tham chiếu từ phân hệ khác → `request_deletion` / `approve_and_purge` bị chặn `409`.
10. **Module bị tắt:** Tắt `Documents` trong `system_modules` → mọi URL trực tiếp trả `404`, job nền dừng xử lý.
=======
# Khai báo custom Documents

> Tài liệu thiết kế Tuần 1 (G0) cho phần việc **Thành viên 1 – Quản lý cây thư mục và AI phân loại**, lập theo mẫu mục 4 của [CUSTOMIZATION_GUIDE.md](../../CUSTOMIZATION_GUIDE.md). **Không code nghiệp vụ chính trước khi Leader/chủ nghiệp vụ duyệt các mục chờ xác nhận G0.**

- **Mã thay đổi / người phụ trách:** `DOC-TV1-W1-DESIGN` — Thành viên 1 (Quản lý cây thư mục & AI phân loại). Nguyễn Trường Duy / Tduy69420
- **Ngày lập / trạng thái:** 26/12/2026 — Dự thảo thiết kế Tuần 1 (chờ review G0 và ký nhận liên thành viên TV2–TV5).
- **Xác nhận đã đọc tài liệu bắt buộc:**
  - [x] [CUSTOMIZATION_GUIDE.md](../../CUSTOMIZATION_GUIDE.md)
  - [x] [đặc-tả-kiến-trúc-ngữ-cảnh-dự-án-erp-core.md](../../đặc-tả-kiến-trúc-ngữ-cảnh-dự-án-erp-core.md)
  - [x] [REQUIREMENTS.md chung](../../REQUIREMENTS.md)
  - [x] [Modules/Documents/REQUIREMENTS.md](REQUIREMENTS.md)
  - [x] [AI_REQUIREMENTS_STANDARD.md](../../AI_REQUIREMENTS_STANDARD.md)
  - [x] [REFERENCE_SOURCES.md](../../REFERENCE_SOURCES.md)
  - [x] [IMPLEMENTATION_AUDIT.md](../../IMPLEMENTATION_AUDIT.md)
  - [x] [STUDENT_EXAMPLES.md](../../STUDENT_EXAMPLES.md) và [Examples/README.md](Examples/README.md)
  - *Lưu ý:* tệp `.github/PULL_REQUEST_TEMPLATE.md` được nhắc trong hướng dẫn custom hiện **chưa tồn tại** trong repo local này; cần Leader bổ sung hoặc chốt mẫu PR khi tích hợp.

- **FR, MF, AC liên quan:**
  - **Trong phạm vi thiết kế & triển khai gần (Tuần 1 → Tuần 2–3):** `DOC-FR-01` → `DOC-MF-01` → `DOC-AC-01`, hợp đồng `DOC-RQ-CORE-01` (và ràng buộc không lộ tên thư mục ngoài quyền liên quan `DOC-AC-04`).
  - **Trong phạm vi khởi tạo G0 (sẽ huấn luyện & tích hợp Tuần 4–5):** `DOC-FR-06` → `DOC-MF-06` → `DOC-AC-06` (`DOC-AI-01-RQ-01..10`).
  - **Phạm vi phối hợp liên thành viên:** TV2 (`DOC-MF-02`), TV3 (`DOC-MF-03` & `DOC-AI-02`), TV4 (`DOC-MF-04`), TV5 (`DOC-MF-05`).

- **Phần mềm tham khảo, phiên bản, URL, mục/trang và hành vi được dẫn chứng:**
  1. **Odoo 18 — Documents** (`DOC-FR-01` / `DOC-MF-01`, xem [REFERENCE_SOURCES.md](../../REFERENCE_SOURCES.md)):
     - URL: https://www.odoo.com/documentation/18.0/applications/productivity/documents.html
     - Hành vi được dẫn chứng: tổ chức tài liệu theo workspace/folder dạng cây, di chuyển tài liệu/thư mục giữa các vị trí, quản lý quyền chia sẻ chi tiết theo người dùng trên thư mục qua menu Share và kế thừa quyền cơ sở từ thư mục cha.
  2. **Odoo 19 — AI / AI document sort** (`ODOO-SORT`, `DOC-FR-06` / `DOC-MF-06`):
     - URL: https://www.odoo.com/documentation/19.0/applications/productivity/ai/document_sort.html
     - Hành vi được dẫn chứng: cấu hình phân loại/định tuyến tài liệu vào thư mục đích theo cấu trúc thư mục với danh sách hành động được kiểm soát.
     - *Ranh giới tham khảo:* kiến trúc model tự huấn luyện, cách gán nhãn, kiểm tra quyền đích, bước con người xác nhận và ngưỡng định lượng đều là yêu cầu riêng của ERP.Core, **không** gán cho thuật toán nội bộ của Odoo.

- **Phần giữ nguyên từ nguồn / phần cần chủ nghiệp vụ xác nhận (G0):**
  - *Kế thừa hành vi đã dẫn chứng:* cấu trúc cây thư mục cha–con, di chuyển tài liệu/thư mục, phân quyền chia sẻ theo thư mục/kế thừa cha, gợi ý định tuyến vào thư mục theo kiểm soát.
  - *Các policy chưa có căn cứ từ nguồn — **CHỜ XÁC NHẬN G0**, không tự hard-code mặc định:*

| Mã G0 | Hạng mục cần chốt | Câu hỏi mở | Phương án đề xuất trình duyệt | Trạng thái |
| --- | --- | --- | --- | --- |
| G0-DOC-01 | Không gian gốc (`scope_key`) | Một cây chung toàn hệ thống hay tách nhiều root workspace theo phòng ban/đơn vị? Ai được tạo thư mục gốc? | Hỗ trợ `scope_key` (mặc định `'global'` khi chưa bật đa đơn vị; cho phép tách `'unit:<id>'`), chỉ role có `documents.folder.create_root` mới tạo root. | Chờ xác nhận G0 |
| G0-DOC-02 | Quy tắc đặt tên thư mục | Phân biệt hoa/thường khi check trùng tên cùng cấp? Độ dài tối đa? Danh sách ký tự cấm? | Cắt khoảng trắng đầu/cuối, chặn `/`, `\`, ký tự điều khiển, `.`, `..`, tối đa 180 ký tự; so trùng bằng `normalized_name` (Unicode lowercase + gộp khoảng trắng). | Chờ xác nhận G0 |
| G0-DOC-03 | Độ sâu cây tối đa (`max_depth`) | Giới hạn bao nhiêu tầng (phục vụ kiểm thử cây sâu và hiệu năng)? | Đề xuất cấu hình `max_depth = 16` trong `Config/options.php` (không hard-code trong service). | Chờ xác nhận G0 |
| G0-DOC-04 | Thay đổi quyền nhạy cảm khi di chuyển | Khi nào một thao tác `move` bị coi là thay đổi quyền nhạy cảm cần xác nhận + nhập lý do? Có đổi `owner_id` khi di chuyển khác nhánh không? | Giữ nguyên `owner_id`; coi là nhạy cảm khi (a) thêm bất kỳ chủ thể có quyền cao hơn/mới so với nguồn, hoặc (b) thu hẹp quyền của người đang được chia sẻ trực tiếp trên nguồn/hậu duệ. | Chờ xác nhận G0 |
| G0-DOC-05 | Quyền mặc định & cắt kế thừa | Thư mục con mới tạo mặc định kế thừa cha (`inherit_acl = true`) hay riêng tư? Ai được tắt kế thừa? | Mặc định `inherit_acl = true`; chỉ Owner/Manager có quyền `documents.folder.override_acl` mới được tắt (chốt cùng TV4). | Chờ xác nhận G0 |
| G0-DOC-06 | Trùng tên với thư mục đã xóa/lưu trữ | Thư mục đang ở `trashed` hoặc `archived` có giữ chỗ tên gốc không? Có cho xóa/lưu trữ thư mục không rỗng? | Chốt cùng TV5; thiết kế dự phòng cột `active_unique_slot` (`1` khi `active`, `null` hoặc UUID khi `trashed` — chi tiết tại tài liệu thiết kế). | Chờ xác nhận G0 |
| G0-DOC-07 | Kiểu khóa chính toàn phân hệ | Toàn bộ bảng `doc_*` dùng `uuid` (chống đoán ID/IDOR như `training_records`) hay `bigint` (giống `Modules/AI`)? | Đề xuất `uuid` (String 36, validate `Str::isUuid()` trả `404` trước khi query); giữ `foreignId` (`bigint`) khi trỏ sang `users.id`. | Chờ xác nhận G0 |
| G0-DOC-08 | Taxonomy & mapping `DOC-AI-01` | Bộ nhãn loại tài liệu ERP chuẩn, danh sách thư mục đích mặc định, lớp `unknown`, nguồn dữ liệu hợp pháp ≥ 2.000 mẫu độc lập? | Xem chi tiết trong [Docs/ai01_experiment_protocol.md](Docs/ai01_experiment_protocol.md). | Chờ xác nhận G0 |
| G0-DOC-09 | Ngân sách phần cứng & ngưỡng AI | Cấu hình CPU/GPU/RAM nội bộ để train & infer `DOC-AI-01`; giữ nguyên ngưỡng `Classification` (Macro-F1 ≥ 0,75; recall/lớp ≥ 0,60; ECE ≤ 0,10)? | Giữ nguyên ngưỡng đề bài cho tới khi hoàn thành kiểm tra khả thi G0 bằng văn bản. | Chờ xác nhận G0 |

- **Phạm vi triển khai đợt này (Tuần 1); phần chưa triển khai:**
  - **Đợt này (Tuần 1):** hồ sơ thiết kế gồm file này và 4 tài liệu chi tiết trong `Modules/Documents/Docs/`:
    - [folder-tree-design.md](Docs/folder-tree-design.md) — ERD, schema tương thích 3 DBMS, PHP Enum, thuật toán create/rename/move/lock, chống cycle đồng thời, ACL diff, AI expiry, wireframe UI.
    - [api-contract-folders.md](Docs/api-contract-folders.md) — bảng route, request/response/error JSON, permission, idempotency, revision.
    - [team-contracts.md](Docs/team-contracts.md) — hợp đồng dữ liệu & hàm giao tiếp với TV2, TV3, TV4, TV5.
    - [ai01_experiment_protocol.md](Docs/ai01_experiment_protocol.md) — khung G0 cho `DOC-AI-01` (dữ liệu, leakage guard, baseline, ablation, metric, local-only).
  - **Chưa triển khai trong Tuần 1:** migration, model, controller, service, view, provider, seeder, route mới (Tuần 2–3); pipeline huấn luyện/đánh giá/tích hợp `DOC-AI-01` (Tuần 4–5); bộ kiểm thử tích hợp & báo cáo nghiệm thu (Tuần 6). Vùng thực hành `/modules/documents/examples` và bảng `training_*` giữ nguyên, không bị sửa hoặc đổi tên.

- **Route, method, tên route, request/response và lỗi:**
  - Đầy đủ tại [Docs/api-contract-folders.md](Docs/api-contract-folders.md). Tóm tắt prefix `/modules/documents`:
    - `GET /tree`, `GET /folders/{folder}/children`, `POST /folders`, `PATCH /folders/{folder}`, `POST /folders/{folder}/move-preview`, `POST /folders/{folder}/move`, `POST /items/{document}/move-preview`, `POST /items/{document}/move`, `GET /folders/{folder}/events`.
  - Giữ nguyên route thực hành hiện có `/modules/documents/examples` (không ghi đè).
  - Lưu ý scanner [app/Providers/ModuleServiceProvider.php](../../app/Providers/ModuleServiceProvider.php) tự bọc `['web', 'module.active:Documents']` cho `Routes/web.php`, trả `404` khi module tắt. `Routes/api.php` (nếu bổ sung ở Tuần 2) phải do `Modules\Documents\Providers\ModuleServiceProvider` tự nạp kèm middleware bảo vệ.

- **Vai trò, permission, phạm vi doanh nghiệp/bản ghi:**
  - Module gate: `access Documents` (đã được seeder lõi tạo).
  - Action permissions đề xuất (seeder riêng `DocumentsPermissionSeeder` ở Tuần 2, **không** chạy lại `DatabaseSeeder` lõi trên môi trường chung): `documents.folder.create_root`, `documents.folder.manage`, `documents.folder.move`, `documents.folder.override_acl`, `documents.ai.classify`.
  - Quyền bản ghi (row-level ACL) do `FolderAclService` (TV4 sở hữu chính) kiểm tra tại server cho từng thao tác đọc cây, tạo, đổi tên, di chuyển nguồn/đích và xem lịch sử. Không dùng việc ẩn nút/cây ở UI làm bảo vệ; tính cả tác động của Super Admin bypass trong `AppServiceProvider`.
  - Ràng buộc `DOC-AC-04`: truy vấn cây thư mục và lỗi trả về không được làm lộ tên/số lượng thư mục hoặc tài liệu ngoài quyền.

- **Bảng dữ liệu, khóa, trạng thái, unique/index, dữ liệu gốc thuộc module nào:**
  - Tất cả bảng thuộc module `Documents` (tiền tố `doc_`, chi tiết từng cột/index/FK tại [Docs/folder-tree-design.md](Docs/folder-tree-design.md)):
    - TV1 sở hữu thiết kế: `doc_folders`, `doc_folder_closures`, `doc_folder_events`, `doc_tree_locks`.
    - Tham chiếu hợp đồng liên thành viên (không tạo trùng): `doc_documents` (TV2), `doc_document_versions` (TV2/TV3), `doc_acls` / `doc_shares` (TV4), `doc_retention_holds` (TV5).
    - Dự thảo cho Tuần 4–5 (`DOC-AI-01`): `doc_ai_jobs`, `doc_ai_proposals`.
  - Dữ liệu gốc `Documents` là nguồn cho `AI`, `Knowledge`, `Sign`, `Discuss` theo bảng ranh giới dữ liệu chung trong [REQUIREMENTS.md](../../REQUIREMENTS.md).
  - Ràng buộc đa DBMS: **không** dùng `ENUM` ở tầng DB (dùng `string` + PHP Enum); index/FK/unique ≤ 64 ký tự (thực tế ≤ 24 ký tự); `restrictOnDelete()` cho FK tự tham chiếu và audit (tránh lỗi multiple cascade paths trên SQL Server); dùng `parent_scope_key` để unique tên ở thư mục gốc hoạt động đồng nhất trên MySQL 8, PostgreSQL 15 và SQL Server 2022.

- **Migration mới, chuyển đổi dữ liệu cũ, phục hồi và tương thích phiên bản:**
  - Chưa tạo migration trong Tuần 1.
  - Kế hoạch Tuần 2: tạo migration mới trong `Modules/Documents/Database/Migrations/` và nạp qua `$this->loadMigrationsFrom(...)` trong `Modules\Documents\Providers\ModuleServiceProvider`.
  - Dữ liệu cũ: không đụng hoặc migrate bảng `training_*`; không tự hợp nhất với bảng `ai_documents` của `Modules/AI/` khi chưa có quyết định G0/tích hợp riêng.
  - Phục hồi: schema chỉ thêm bảng `doc_*` mới; `down()` chỉ dùng ở môi trường dev/test; môi trường chung luôn có bản sao lưu trước khi migrate. Kiểm thử bắt buộc trên bản cài mới và nâng cấp bản có sẵn trên cả MySQL 8 (tối thiểu) và rà soát tương thích PostgreSQL 15 / SQL Server 2022.

- **Service, event/job, queue, timeout, retry, idempotency:**
  - Tuần 2–3 (`DOC-MF-01`, đồng bộ trong transaction ngắn): `FolderTreeService`, `FolderMoveService`, `FolderNameNormalizer`, `FolderAclDiffPresenter`. Mọi lệnh ghi tạo/sửa/di chuyển nằm trong `DB::transaction()`, có khóa `doc_tree_locks` theo `scope_key` + `lockForUpdate()` theo thứ tự ID tăng dần, kiểm tra `revision` (`409` nếu lệch) và `idempotency_key` (bắt `UniqueConstraintViolationException` sau rollback theo mẫu [Drafts.php](../../app/Training/Drafts.php)).
  - Tuần 4–5 (`DOC-MF-06`, bất đồng bộ): `ClassifyDocumentJob` dispatch qua `DB::afterCommit()`, sử dụng queue riêng (ví dụ `documents-ai` — **phải khai báo worker mới trong `docker-compose.yml` ở Tuần 4** để Leader review, không chỉ đặt tên trong code). Có `run_token`/lease, timeout < `DB_QUEUE_RETRY_AFTER`, retry có giới hạn, idempotency key và đánh dấu `expired` khi nguồn/ACL/`tree_version` thay đổi.

- **Config/env mới, giá trị mặc định; không ghi secret:**
  - Kế hoạch Tuần 2 tạo `Modules/Documents/Config/options.php` (namespace `documents_options`), không ghi secret:
    - `max_depth` => `16` *(chờ G0-DOC-03)*
    - `max_name_length` => `180` *(chờ G0-DOC-02)*
    - `page_size` => `50`
    - `default_scope_key` => `'global'` *(chờ G0-DOC-01)*
    - `id_strategy` => `'uuid'` *(chờ G0-DOC-07)*
  - Chưa thêm biến `.env` mới ở Tuần 1.

- **Module/API nội bộ phụ thuộc; hợp đồng tích hợp:**
  - Phụ thuộc lõi (chỉ đọc/sử dụng, không sửa): `App\Models\User` (`users.id` kiểu `bigint`), `App\Http\Middleware\EnsureModuleIsActive`, `spatie/laravel-permission`, `Illuminate\Support\Facades\DB`.
  - Hợp đồng nội bộ với `AI`, `Knowledge`, `Sign`, `Discuss`: khi tài liệu hoặc thư mục di chuyển, chỉ cập nhật vị trí cây và `tree_version`, **giữ nguyên** `document_id` / `version_id` và kiểm tra ACL tại thời điểm truy xuất; các sự kiện liên phân hệ (nếu kích hoạt ở giai đoạn sau) sẽ mang mã hồ sơ nguồn, mã sự kiện chống trùng và phiên bản dữ liệu.
  - Hợp đồng nội bộ giữa TV1–TV5: xem [Docs/team-contracts.md](Docs/team-contracts.md).

- **Kiểm tra ánh xạ từng AC, dữ liệu kiểm tra và kết quả:**
  - *Trạng thái Tuần 1:* chưa có kiểm thử runtime vì chưa triển khai code. Ma trận kịch bản thiết kế cho `DOC-AC-01`, `DOC-RQ-CORE-01` và phần giao thoa `DOC-AC-04` nằm tại mục 8 của [Docs/folder-tree-design.md](Docs/folder-tree-design.md) (bao gồm: chặn move vào chính nó/nhánh con, race condition 2 move đồng thời, đổi `revision` gây `409`, retry cùng `idempotency_key`, move làm đổi ACL nhạy cảm, tên dài/ký tự cấm/cây sâu, không lộ tên thư mục ngoài quyền, tắt module trả `404`).

- **Cách triển khai, smoke test và khôi phục:**
  - *Tuần 1:* chỉ là thay đổi tài liệu Markdown trong `Modules/Documents/`; không cần rebuild Docker, không cần migrate, khôi phục bằng revert commit tài liệu trên fork.
  - *Tuần 2–3 (dự kiến):* `migrate` trên dev riêng → chạy seeder permission riêng → `optimize:clear` → kiểm tra `route:list --path=modules/documents` → chạy test unit/feature theo ma trận AC → kiểm tra tắt module tại Super Admin trả `404`.

- **Nếu có AI (`DOC-AI-01` — chuẩn bị G0, chưa huấn luyện ở Tuần 1):**
  - Chức năng của TV1: `DOC-AI-01` (*Phân loại tài liệu và đề xuất vị trí trong cây thư mục*, truy vết `DOC-FR-06` / `DOC-MF-06` / `DOC-AC-06`). Chức năng thứ hai của phân hệ là `DOC-AI-02` do TV3 phụ trách.
  - Chi tiết dữ liệu ứng viên (sàn 2.000 đối tượng độc lập), split chống leakage, 2 baseline (keyword/template rules & TF-IDF classifier), model tự fine-tune (hierarchical classifier + reject threshold), 2 ablation, ngưỡng `Classification`, môi trường nội bộ Docker và ràng buộc cấm API bên thứ ba (`LOCAL-01..03`) tại [Docs/ai01_experiment_protocol.md](Docs/ai01_experiment_protocol.md).
  - *Trạng thái:* chưa tải dữ liệu, chưa có checkpoint, chưa đo metric; **không** tuyên bố đạt G0–G4 cho tới khi Leader/chủ nhiệm ký duyệt dữ liệu và giao thức.

- **Người review / Leader tích hợp / PR:**
  - Người review kỹ thuật: *Điền tên Leader + TV2/TV3/TV4/TV5 review hợp đồng liên thành viên.*
  - Người tích hợp lên repo gốc: *Chỉ Leader theo mục 3 `CUSTOMIZATION_GUIDE.md`.*
  - Link PR từ fork: *Cập nhật sau khi xác nhận repo gốc `upstream` và tạo fork cá nhân.*
