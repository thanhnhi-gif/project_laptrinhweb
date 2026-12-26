# Hợp đồng giao tiếp liên thành viên — Phân hệ Documents (Tuần 1)

> Tài liệu dùng để TV1, TV2, TV3, TV4, TV5 **chốt tên bảng, cột khóa, trạng thái và giao diện Service** ngay cuối Tuần 1, tránh xung đột khi bắt đầu code song song ở Tuần 2.
> Trạng thái hiện tại: **Chờ 4 thành viên còn lại & Leader xác nhận ký nhận**.

---

## 1. Thỏa thuận chung toàn nhóm (đề xuất G0)

| Mục | Đề xuất của TV1 | Cần xác nhận bởi | Trạng thái |
| --- | --- | --- | --- |
| Kiểu PK cho bảng `doc_*` | `uuid` (`string(36)`) để chống đoán ID/IDOR; FK trỏ `users.id` dùng `bigint` (`foreignId`) | Cả nhóm (TV1–TV5) & Leader | Chờ xác nhận |
| Tiền tố bảng | `doc_` (tách biệt với `training_*` và `ai_*`) | Cả nhóm | Chờ xác nhận |
| Đa hệ quản trị CSDL | Không DB `ENUM`, index/FK ≤ 64 ký tự, `restrictOnDelete()` cho self-FK/audit, tránh raw SQL riêng | Cả nhóm | Chờ xác nhận |
| Scope/đơn vị | Dùng chung `scope_key` (mặc định `'global'` khi chưa bật đa đơn vị) | Cả nhóm & Leader | Chờ xác nhận |
| Provider duy nhất | `Modules\Documents\Providers\ModuleServiceProvider` (1 file chung — TV nào thêm migration/view/config chỉ thêm đường dẫn hoặc dùng chung `Database/Migrations`) | Cả nhóm | Chờ xác nhận |
| Quy trình Git | Commit trên fork cá nhân, PR nhỏ theo từng chức năng; chỉ Leader push/merge repo gốc | Cả nhóm & Leader | Chờ xác nhận |

---

## 2. Hợp đồng chi tiết giữa TV1 và từng thành viên

### 2.1. TV1 ↔ TV2 (Upload và xử lý tài liệu — `DOC-MF-02`)
| Chiều | Nội dung hợp đồng | Ràng buộc bắt buộc |
| --- | --- | --- |
| **TV1 → TV2** | Bảng `doc_folders` + hàm `FolderTreeService::assertUploadTarget(User $user, string $folderId): Folder` | Đảm bảo thư mục tồn tại, `status === 'active'`, đúng `scope_key`, user có quyền upload. |
| **TV2 → TV1** | Bảng `doc_documents` có tối thiểu: `id` (uuid), `scope_key`, `folder_id` (FK → `doc_folders.id`, `restrict`), `owner_id`, `title`, `status`, `revision` (`unsignedInteger`), `current_version_id` (nullable). | Khi upload, không nhận `owner_id` hay `status` từ client. |
| **TV2 → TV1 (cho `DOC-AI-01` Tuần 3–5)** | Đầu ra snapshot đã parse của bản hiện hành: `document_id`, `version_id`, `sha256`, `parse_status` (`ready`/`warning`/`failed`), `markdown_sanitized` / text đã trích, `page_token_offsets` (nếu có), `warnings[]` (ít chữ / cần OCR / ký hiệu lỗi). | Không gửi file lỗi/chưa parse thành input "sẵn sàng" (`DOC-AC-02`); tách rõ `parse_status` để `DOC-AI-01` xử lý ca khó scan lỗi. |

### 2.2. TV1 ↔ TV3 (Quản lý phiên bản và AI metadata — `DOC-MF-03`, `DOC-AI-02`)
| Chiều | Nội dung hợp đồng | Ràng buộc bắt buộc |
| --- | --- | --- |
| **TV1 → TV3** | Di chuyển tài liệu hoặc thư mục **không** tạo bản phiên bản mới, **không** đổi `document_id` hay `current_version_id`, giữ nguyên tính bất biến của lịch sử trích dẫn (`DOC-AC-03`). | `doc_folder_events` chỉ lưu metadata di chuyển. |
| **TV3 → TV1** | Tín hiệu/service hook khi công bố phiên bản mới (`document.version_promoted`): cung cấp `document_id`, `old_version_id`, `new_version_id`, `revision`. | TV1 dùng hook này ở Tuần 4–5 để đánh dấu `expired` các đề nghị `DOC-AI-01` đang trỏ tới `old_version_id`. |
| **TV1 ↔ TV3 (Phối hợp 2 task AI)** | Thống nhất **không cộng trùng** số mẫu khi báo cáo nếu có dùng chung kho tài liệu cho `DOC-AI-01` và `DOC-AI-02` (mỗi task vẫn có nhãn, split, baseline, loss, checkpoint và evaluation report riêng theo `DATA-04`). | Không gọi API bên thứ ba (`LOCAL-01`). |

### 2.3. TV1 ↔ TV4 (Chia sẻ, tìm kiếm và phân quyền — `DOC-MF-04`)
| Chiều | Nội dung hợp đồng | Ràng buộc bắt buộc |
| --- | --- | --- |
| **TV1 → TV4** | Bảng `doc_folder_closures` (`ancestor_id`, `descendant_id`, `depth`), cột `doc_folders.inherit_acl`, `doc_folders.owner_id`, `doc_folders.tree_version`. | TV4 truy vấn kế thừa ACL theo tổ tiên mà không cần đệ quy; khi ACL thay đổi cần báo cho TV1 để `expired` đề nghị AI cũ. |
| **TV4 → TV1** | Giao diện **`FolderAclService`** (hoặc tên class thống nhất cuối Tuần 1): | Không tự mở rộng ACL ngầm khi di chuyển; tôn trọng `DOC-AC-04`. |

Chữ ký hàm đề xuất cho `FolderAclService` (thống nhất với TV4):
```php
interface FolderAclContract
{
    public function scopeReadableFolders(Builder $query, User $user): Builder;
    public function canViewFolder(User $user, Folder $folder): bool;
    public function canCreateChild(User $user, Folder $parent): bool;
    public function canManageFolder(User $user, Folder $folder): bool;
    public function canMoveFolderOut(User $user, Folder $source): bool;
    public function canMoveFolderIn(User $user, ?Folder $targetParent, string $scopeKey): bool;
    public function canMoveDocumentOut(User $user, string $documentId): bool;
    public function canOverrideAcl(User $user, Folder $folder): bool;
    /**
     * Trả về kết quả diff an toàn (không lộ tên/email người ngoài quyền xem của $actor).
     * Keys: is_sensitive (bool), expands_access (bool), revokes_existing_access (bool),
     *       requires_confirmation (bool), summary (string)
     */
    public function diffAclOnMove(User $actor, string $entityType, string $entityId, ?Folder $targetParent): array;
}
```
> *Lưu ý quan trọng về Super Admin:* theo `CUSTOMIZATION_GUIDE.md`, `AppServiceProvider` có Gate bypass cho Super Admin. Khi kiểm thử quyền (bao gồm ca kiểm thử AI của TV4 ở Tuần 5), phải test bằng tài khoản thường **có/không** quyền, và chốt rõ liệu thao tác nhạy cảm (`move` có đổi ACL) có đòi xác nhận ngay cả với Super Admin hay không.

### 2.4. TV1 ↔ TV5 (Lưu trữ, thu hồi và xóa tài liệu — `DOC-MF-05`)
| Chiều | Nội dung hợp đồng | Ràng buộc bắt buộc |
| --- | --- | --- |
| **TV1 → TV5** | Cột `doc_folders.status` (`active` \| `archived` \| `trashed`), `active_unique_slot`, `parent_scope_key`, và bảng `doc_folder_closures`. | TV5 không được xóa vật lý dòng `doc_folders` còn tham chiếu `doc_folder_closures` / `doc_documents` / `doc_folder_events` (`restrictOnDelete()`). |
| **TV5 → TV1** | Quy tắc đã chốt từ khảo sát lưu trữ & xóa Tuần 1: (a) có cho archive/trash thư mục không rỗng không, (b) thư mục `archived` có giữ chỗ tên không, (c) khi khôi phục thư mục con mà cha đang `trashed` thì xử lý sao, (d) hook khi tài liệu/thư mục bị `archive`/`revoke`/`trash` để TV1 đánh dấu `expired` mọi AI proposal liên quan. | Giữ nhất quán `DOC-AC-05` và `DOC-RQ-CORE-05` (không hồi sinh file hoặc để đề nghị AI trỏ vào thư mục đã thu hồi/xóa). |

---

## 3. Biên bản ký nhận (điền sau buổi họp cuối Tuần 1)

| Vai trò | Họ tên / GitHub | Đã xác nhận hợp đồng | Ghi chú / điểm cần sửa |
| --- | --- | --- | --- |
| TV1 (Cây thư mục & AI phân loại) |Nguyễn Trường Duy / Tduy69420 | `[ ]` | Đã soạn dự thảo |
| TV2 (Upload & xử lý tài liệu) | | `[ ]` | |
| TV3 (Phiên bản & AI metadata) | | `[ ]` | |
| TV4 (Chia sẻ, tìm kiếm & ACL) | | `[ ]` | |
| TV5 (Lưu trữ, thu hồi & xóa) | | `[ ]` | |
