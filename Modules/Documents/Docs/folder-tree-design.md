# Thiết kế kỹ thuật cây thư mục — `DOC-MF-01` (`DOC-RQ-CORE-01`)

> Phạm vi: Tuần 1 — Thành viên 1 (Quản lý cây thư mục và AI phân loại).
> Liên quan: `DOC-FR-01`, `DOC-MF-01`, `DOC-AC-01`, `DOC-RQ-CORE-01`, ràng buộc không lộ thông tin `DOC-AC-04` và điểm giao thoa `DOC-MF-06`.
> Quy tắc đã có dấu **`[Chờ G0]`** là đề xuất thiết kế, **chưa** phải chính sách nghiệp vụ đã chốt.

---

## 1. Kiến trúc tổng thể & lựa chọn mô hình cây

Dự án phải tương thích đồng thời **MySQL 8.0+**, **PostgreSQL 15+** và **MS SQL Server 2022** (không dùng SQL đặc thù từng DBMS, không dùng Recursive CTE raw SQL). Do đó thiết kế kết hợp:

- **Adjacency List (`parent_id`)** trong `doc_folders`: lưu quan hệ cha–con trực tiếp, đơn giản và rõ ràng.
- **Closure Table (`doc_folder_closures`)**: lưu mọi cặp `(ancestor_id, descendant_id, depth)` kể cả tự thân (`depth = 0`).
  - Kiểm tra vòng lặp `target_parent` có thuộc cây con của `source` chỉ cần **1 query `EXISTS`** chạy giống hệt trên 3 DBMS.
  - Truy vấn breadcrumb, danh sách tổ tiên (tính ACL kế thừa) và toàn bộ cây con (cập nhật `depth`, expire AI proposals) chỉ cần `JOIN`, **không cần đệ quy** và không bị lỗi giới hạn độ sâu CTE.
  - Đổi tên thư mục không cần cập nhật lại đường dẫn chuỗi của hàng nghìn thư mục con (an toàn hơn Materialized Path).
- **Khóa miền cây (`doc_tree_locks`)**: một dòng khóa cho mỗi `scope_key`, khóa bi quan (`lockForUpdate()`) ở đầu giao dịch di chuyển thư mục để triệt tiêu hoàn toàn race condition kiểu *User A chuyển `F1 → F2` đồng thời User B chuyển `F2 → F1`* tạo vòng lặp trên cả 3 DBMS.

*Đối chiếu mã mẫu hiện có:* [DependencyGraph.php](../../../app/Training/DependencyGraph.php) dùng thuật toán Kahn `O(V + E)` cho snapshot tĩnh trong [Examples/Workflow.php](../Examples/Workflow.php). Trong production, Kahn vẫn có thể tái sử dụng làm hàm kiểm tra toàn vẹn (health check / reconciler cho cây) và unit test, còn thao tác trực tuyến dùng Closure Table + `doc_tree_locks`.

---

## 2. Sơ đồ ERD

```mermaid
erDiagram
    users ||--o{ doc_folders : "owns / creates / updates"
    users ||--o{ doc_folder_events : "acts"
    doc_folders ||--o{ doc_folders : "parent_id (restrict)"
    doc_folders ||--o{ doc_folder_closures : "ancestor_id (restrict)"
    doc_folders ||--o{ doc_folder_closures : "descendant_id (restrict)"
    doc_folders ||--o{ doc_documents : "contains (TV2)"
    doc_folders ||--o{ doc_acls : "grants (TV4)"
    doc_documents ||--o{ doc_document_versions : "versions (TV2/TV3)"
    doc_documents ||--o{ doc_ai_proposals : "suggested move (W4-5)"
    doc_folders ||--o{ doc_ai_proposals : "target candidate (W4-5)"
    doc_tree_locks ||--o{ doc_folders : "serializes scope_key"

    doc_tree_locks {
        string scope_key PK
        bigint lock_epoch
        timestamp updated_at
    }

    doc_folders {
        uuid id PK
        string scope_key
        uuid parent_id FK
        string parent_scope_key
        bigint owner_id FK
        string name
        string normalized_name
        string active_unique_slot
        string doc_type_hint
        boolean inherit_acl
        smallint depth
        string status
        int revision
        int tree_version
        bigint created_by FK
        bigint updated_by FK
        timestamps created_updated_at
    }

    doc_folder_closures {
        uuid ancestor_id PK,FK
        uuid descendant_id PK,FK
        smallint depth
    }

    doc_folder_events {
        bigint id PK
        string scope_key
        string entity_type
        uuid entity_id
        string action
        bigint actor_id FK
        uuid idempotency_key
        string request_hash
        json before_state
        json after_state
        text reason
        timestamp created_at
    }

    doc_documents {
        uuid id PK
        string scope_key
        uuid folder_id FK
        uuid current_version_id FK
        bigint owner_id FK
        string status
        int revision
    }

    doc_document_versions {
        uuid id PK
        uuid document_id FK
        int version_number
        string sha256
        string parse_status
    }

    doc_acls {
        uuid id PK
        string resource_type
        uuid resource_id
        string subject_type
        bigint subject_id
        string action
        string status
    }

    doc_ai_proposals {
        uuid id PK
        uuid document_id FK
        uuid source_version_id FK
        uuid suggested_folder_id FK
        string predicted_doc_type
        string status
        int source_tree_version
    }
```

> Lưu ý: `doc_documents`, `doc_document_versions`, `doc_acls` thuộc quyền sở hữu thiết kế chính của TV2/TV3/TV4; các cột ở trên chỉ thể hiện khóa giao tiếp tối thiểu (xem [team-contracts.md](team-contracts.md)). `doc_ai_proposals` là bản nháp thiết kế phục vụ Tuần 4–5 (`DOC-AI-01`).

---

## 3. Lược đồ bảng chi tiết & tương thích 3 DBMS

### Quy chuẩn bắt buộc (MySQL 8 / PostgreSQL 15 / SQL Server 2022)
1. **Không dùng DB `ENUM`** → mọi trường trạng thái/loại dùng `string` + PHP 8.3 Enum.
2. **Tên PK/FK/Unique/Index tường minh, ngắn gọn (< 64 ký tự)**. Toàn bộ tên dưới đây ≤ 24 ký tự.
3. **Khóa ngoại tới `users.id`**: dùng `foreignId` (`bigint`), khớp [create_users_table.php](../../../database/migrations/2026_12_14_000000_create_users_table.php).
4. **Không dùng `cascadeOnDelete()`** trên FK tự tham chiếu (`parent_id`), closure table hoặc audit → dùng **`restrictOnDelete()`** (tránh lỗi *multiple cascade paths* trên SQL Server và đảm bảo giữ truy vết chứng cứ).
5. **Bẫy `UNIQUE(..., NULL)` cho thư mục gốc:**
   - MySQL/PostgreSQL cho phép nhiều dòng `(NULL, 'abc')` trùng nhau; SQL Server **chỉ cho phép 1 dòng**.
   - Giải pháp portable: thêm cột **`parent_scope_key`**:
     - Nếu `parent_id === null` → `parent_scope_key = 'root:' . $scopeKey` (ví dụ `'root:global'`).
     - Nếu `parent_id !== null` → `parent_scope_key = (string) $parentId` (UUID 36 ký tự).
   - Đặt `UNIQUE(parent_scope_key, normalized_name, active_unique_slot)` với `active_unique_slot`:
     - `'active'` khi thư mục ở trạng thái `active` hoặc `archived` *(chờ G0-DOC-06 xác nhận xem `archived` có giữ chỗ tên không)*.
     - Gán bằng chính `(string) $id` khi `trashed` để không chặn tạo thư mục mới trùng tên với thư mục trong thùng rác trên cả 3 DBMS (không phụ thuộc filtered unique index hay `NULL` semantics).
6. **Kiểu khóa chính `doc_folders.id`:** đề xuất `uuid` (`string(36)`) `[Chờ G0-DOC-07]` — trước mọi query theo ID từ URL phải kiểm tra `Str::isUuid($id)` và trả `404` nếu không hợp lệ (tránh lỗi SQL cast trên PostgreSQL/SQL Server, giống mẫu [Drafts.php](../../../app/Training/Drafts.php)).
7. **Tìm kiếm không phân biệt hoa/thường:** PostgreSQL `LIKE` phân biệt hoa/thường; mọi kiểm tra trùng tên và tìm kiếm tên thư mục trong cây đều dựa trên cột `normalized_name` đã chuẩn hóa ở PHP (`mb_strtolower` + chuẩn hóa Unicode NFC nếu extension `intl` có sẵn + gộp khoảng trắng), không phụ thuộc collation riêng của từng DBMS.

### 3.1. Bảng `doc_tree_locks`
| Cột | Kiểu Schema Builder | Ràng buộc | Ghi chú |
| --- | --- | --- | --- |
| `scope_key` | `string('scope_key', 64)` | PK `doc_tree_locks_pk` | Ví dụ `'global'` hoặc `'unit:<id>'` `[Chờ G0-DOC-01]` |
| `lock_epoch` | `unsignedBigInteger('lock_epoch')->default(0)` | NOT NULL | Tăng mỗi lần move thư mục thành công |
| `updated_at` | `timestamp('updated_at')->nullable()` | | Thời điểm khóa/cập nhật cuối |

### 3.2. Bảng `doc_folders`
| Cột | Kiểu Schema Builder | Ràng buộc / Index | Ghi chú |
| --- | --- | --- | --- |
| `id` | `uuid('id')->primary()` | PK | `[Chờ G0-DOC-07]` |
| `scope_key` | `string('scope_key', 64)` | NOT NULL | Phạm vi cây/đơn vị `[Chờ G0-DOC-01]` |
| `parent_id` | `uuid('parent_id')->nullable()` | FK `doc_fld_parent_fk` → `doc_folders.id` (`restrict`) | `null` nếu là thư mục gốc |
| `parent_scope_key` | `string('parent_scope_key', 64)` | NOT NULL | `'root:<scope_key>'` hoặc `parent_id` |
| `owner_id` | `foreignId('owner_id')` | FK `doc_fld_owner_fk` → `users.id` (`restrict`) | Lấy từ auth user khi tạo, không nhận từ client |
| `name` | `string('name', 180)` | NOT NULL | Tên hiển thị gốc `[Chờ G0-DOC-02]` |
| `normalized_name` | `string('normalized_name', 180)` | NOT NULL | Khóa chuẩn hóa chống trùng tên |
| `active_unique_slot` | `string('active_unique_slot', 36)` | NOT NULL | `'active'` hoặc `id` khi đã xóa `[Chờ G0-DOC-06]` |
| `doc_type_hint` | `string('doc_type_hint', 60)->nullable()` | | Gợi ý loại tài liệu gắn thư mục cho `DOC-AI-01` `[Chờ G0-DOC-08]` |
| `inherit_acl` | `boolean('inherit_acl')->default(true)` | NOT NULL | Kế thừa quyền từ cha `[Chờ G0-DOC-05]` |
| `depth` | `unsignedSmallInteger('depth')->default(0)` | NOT NULL | `0` = thư mục gốc; ≤ `max_depth` `[Chờ G0-DOC-03]` |
| `status` | `string('status', 24)->default('active')` | NOT NULL | PHP Enum `FolderStatus`: `active`, `archived`, `trashed` |
| `revision` | `unsignedInteger('revision')->default(1)` | NOT NULL | Optimistic locking cho đổi tên/cấu hình/move |
| `tree_version` | `unsignedInteger('tree_version')->default(1)` | NOT NULL | Tăng khi đổi vị trí cây (vô hiệu hóa AI proposal cũ) |
| `created_by` | `foreignId('created_by')->nullable()` | FK `doc_fld_creator_fk` → `users.id` (`restrict`) | Audit |
| `updated_by` | `foreignId('updated_by')->nullable()` | FK `doc_fld_updater_fk` → `users.id` (`restrict`) | Audit |
| `created_at` / `updated_at` | `timestamps()` | | |

**Unique & Index trên `doc_folders`:**
- `unique(['parent_scope_key', 'normalized_name', 'active_unique_slot'], 'doc_fld_scope_name_uq')`
- `index(['parent_id', 'status'], 'doc_fld_parent_st_idx')`
- `index(['owner_id', 'status'], 'doc_fld_owner_st_idx')`
- `index(['scope_key', 'status', 'depth'], 'doc_fld_scope_st_idx')`

### 3.3. Bảng `doc_folder_closures`
| Cột | Kiểu Schema Builder | Ràng buộc / Index | Ghi chú |
| --- | --- | --- | --- |
| `ancestor_id` | `uuid('ancestor_id')` | FK `doc_fld_cls_anc_fk` → `doc_folders.id` (`restrict`) | Tổ tiên (gồm chính nó) |
| `descendant_id` | `uuid('descendant_id')` | FK `doc_fld_cls_desc_fk` → `doc_folders.id` (`restrict`) | Hậu duệ (gồm chính nó) |
| `depth` | `unsignedSmallInteger('depth')` | NOT NULL | `0` = tự thân, `1` = cha trực tiếp |

**PK & Index:**
- `primary(['ancestor_id', 'descendant_id'], 'doc_fld_cls_pk')`
- `index(['descendant_id', 'depth'], 'doc_fld_cls_desc_idx')`

### 3.4. Bảng `doc_folder_events`
| Cột | Kiểu Schema Builder | Ràng buộc / Index | Ghi chú |
| --- | --- | --- | --- |
| `id` | `id()` (`bigint`) | PK | Tự tăng |
| `scope_key` | `string('scope_key', 64)` | NOT NULL | Phạm vi |
| `entity_type` | `string('entity_type', 24)` | NOT NULL | PHP Enum: `folder` \| `document` |
| `entity_id` | `uuid('entity_id')` | NOT NULL | ID folder hoặc document |
| `action` | `string('action', 40)` | NOT NULL | `folder.created`, `folder.renamed`, `folder.moved`, `document.moved`, `acl.confirmed_on_move` |
| `actor_id` | `foreignId('actor_id')` | FK `doc_fld_evt_actor_fk` → `users.id` (`restrict`) | Người thực hiện |
| `idempotency_key` | `uuid('idempotency_key')->nullable()` | | Có giá trị cho thao tác ghi qua API |
| `request_hash` | `string('request_hash', 64)->nullable()` | | SHA-256 của payload chuẩn hóa để chặn tái dùng key cho nội dung khác |
| `before_state` | `json('before_state')->nullable()` | | Snapshot trước (chỉ metadata tối thiểu, **không** dump PII/nội dung file) |
| `after_state` | `json('after_state')->nullable()` | | Snapshot sau |
| `reason` | `text('reason')->nullable()` | | Bắt buộc khi xác nhận thay đổi quyền nhạy cảm |
| `created_at` | `timestamp('created_at')` | NOT NULL | Append-only (không cập nhật/xóa) |

**Unique & Index:**
- `index(['entity_type', 'entity_id', 'created_at'], 'doc_fld_evt_ent_idx')`
- `unique(['actor_id', 'idempotency_key'], 'doc_fld_evt_idem_uq')` — *Lưu ý PostgreSQL/SQL Server:* với dòng không có `idempotency_key` (ví dụ hệ thống nội bộ), luôn sinh UUID thay vì để `NULL` để không vướng khác biệt `UNIQUE(..., NULL)` trên SQL Server!

### 3.5. PHP 8.3 Enums (dự kiến tạo ở Tuần 2)
```php
enum FolderStatus: string {
    case Active = 'active';
    case Archived = 'archived';
    case Trashed = 'trashed';
}

enum FolderEventAction: string {
    case Created = 'folder.created';
    case Renamed = 'folder.renamed';
    case Moved = 'folder.moved';
    case DocumentMoved = 'document.moved';
    case AclConfirmedOnMove = 'acl.confirmed_on_move';
}
```

*Ghi chú ma trận chuyển trạng thái hợp lệ (chốt cùng TV5):* chỉ `active` mới được tạo con và làm nguồn/đích `move`; `archived` / `trashed` bị chặn làm đích di chuyển; chuyển ngược từ `trashed → active` phải kiểm tra lại cha còn `active`, tên không trùng và độ sâu hợp lệ.

---

## 4. Thuật toán nghiệp vụ & kiểm soát đồng thời

### 4.1. Chuẩn hóa & kiểm tra tên thư mục (`FolderNameNormalizer`)
- `trim` đầu/cuối; thay chuỗi whitespace liên tiếp bằng 1 dấu cách đơn.
- Từ chối (`422`) nếu: rỗng; dài hơn `max_name_length` (`180`); bằng `.` hoặc `..`; chứa `/`, `\`, ký tự điều khiển (`\x00-\x1F`, `\x7F`).
- Tạo `normalized_name = mb_strtolower(normalizer_normalize($clean, Normalizer::FORM_C) ?: $clean, 'UTF-8')`.
- Ngăn chặn XSS khi hiển thị: Blade luôn escape `{{ $folder->name }}` (tuyệt đối không `{!! !!}`).

### 4.2. Đảm bảo tồn tại khóa phạm vi (`ensureScopeLockRow`)
Tránh lỗi race khi lần đầu tạo thư mục ở `scope_key` mới:
1. Thử `DB::table('doc_tree_locks')->where('scope_key', $scopeKey)->exists()`.
2. Nếu chưa có, chèn trong transaction con/ngoài `try { ... } catch (UniqueConstraintViolationException)` (bắt sau rollback để PostgreSQL không ở trạng thái aborted transaction, giống mẫu [Drafts.php](../../../app/Training/Drafts.php)).
3. Bên trong transaction chính: gọi `DB::table('doc_tree_locks')->where('scope_key', $scopeKey)->lockForUpdate()->first()`.

### 4.3. Tạo thư mục (`createFolder`)
1. Kiểm tra `idempotency_key` (tra `doc_folder_events` theo `(actor_id, idempotency_key)`):
   - Trùng key + khớp `request_hash` → trả về folder đã tạo (replay an toàn, HTTP `200`).
   - Trùng key + khác `request_hash` → trả `409 Conflict`.
2. Kiểm tra quyền tạo: nếu `parent_id === null` đòi quyền `documents.folder.create_root`; nếu có cha đòi quyền `create_child` trên `parent_id` (TV4).
3. Validate tên, `parent_id` tồn tại, cùng `scope_key` và đang `active`, kiểm tra `parent.depth + 1 ≤ max_depth`.
4. Trong `DB::transaction()`:
   - Khóa `doc_tree_locks` của `scope_key` (và đọc lại cha với `lockForUpdate()` để chắc chắn cha chưa bị chuyển trạng thái/move).
   - Chèn `doc_folders`. Bắt `UniqueConstraintViolationException` sau rollback → trả `422` ("Tên thư mục đã tồn tại trong cùng thư mục cha").
   - Chèn `doc_folder_closures`: `(id, id, 0)` + `INSERT` toàn bộ `(c.ancestor_id, new_id, c.depth + 1)` từ các dòng có `descendant_id = parent_id`.
   - Ghi `doc_folder_events` (`folder.created`).

### 4.4. Đổi tên / cập nhật cấu hình (`updateFolder`)
1. Check `Str::isUuid($folderId)` → sai trả `404`. Check ACL `canManage` → sai trả `403`.
2. Check `idempotency_key` + `request_hash`.
3. Trong `DB::transaction()`:
   - `lockForUpdate()` dòng `doc_folders`.
   - So sánh `$folder->revision === $expectedRevision`; lệch → `409 Conflict`.
   - Nếu không có thay đổi thực tế → trả về bản hiện tại, không tăng `revision`, không ghi audit giả.
   - Nếu đổi `name`: cập nhật `name`, `normalized_name` (unique index chặn trùng). Nếu đổi `inherit_acl`: đòi thêm quyền `documents.folder.override_acl`.
   - Tăng `revision + 1` (và `tree_version + 1` nếu đổi `name` hoặc `doc_type_hint` ảnh hưởng ngữ cảnh `DOC-AI-01` → expire các AI proposal cũ đang `queued`/`running`/`proposed` gắn với thư mục đó!).
   - Ghi `doc_folder_events` (`folder.renamed`).

### 4.5. Di chuyển thư mục (`moveFolder` — luồng trọng yếu `DOC-MF-01` / `DOC-AC-01`)
**Tách 2 chế độ:**
- **Preview (`move-preview`):** chỉ đọc, không khóa ghi, trả về đường dẫn trước/sau, danh sách vấn đề (`cycle`, `max_depth`, `name_conflict`, `status_invalid`, `scope_mismatch`), và `acl_diff` (ẩn danh sách người dùng ngoài phạm vi được phép xem của actor).
- **Execute (`move`):** thực thi trong `DB::transaction()`:
  1. Kiểm tra `idempotency_key` trước (nếu đã có và khớp `request_hash` → replay kết quả cũ; khác → `409`).
  2. Khóa `doc_tree_locks` cho `scope_key` (ngăn 2 giao dịch move ngược nhau cùng qua kiểm tra cycle). *Không hỗ trợ move xuyên `scope_key` trong phiên bản 1; nếu cần sau này thì khóa cả 2 `scope_key` theo thứ tự bảng chữ cái để tránh deadlock.*
  3. Khóa các dòng liên quan (`source` và `target_parent` nếu có) theo thứ tự **ID tăng dần**.
  4. Kiểm tra lại toàn bộ điều kiện (tại thời điểm đã khóa, không tin dữ liệu preview cũ):
     - `source` tồn tại & `status === active`; `target_parent` (nếu khác `null`) tồn tại, cùng `scope_key` & `status === active`.
     - Quyền nguồn (`canMoveOut`) và quyền đích (`canMoveIn`; nếu về root cần `create_root`) đều hợp lệ → nếu không trả `403`.
     - **Chống ghi đè:** `source.revision === expected_revision` → nếu không trả `409`.
     - **No-op:** nếu `target_parent_id === source.parent_id` → trả ngay trạng thái hiện tại, không tăng `revision` hay ghi audit giả.
     - **Cấm tự chuyển vào chính nó:** `target_parent_id === source.id` → trả `422` (`CANNOT_MOVE_INTO_SELF`).
     - **Cấm vòng lặp:**
       ```php
       $isDescendant = $targetParentId !== null && DB::table('doc_folder_closures')
           ->where('ancestor_id', $source->id)
           ->where('descendant_id', $targetParentId)
           ->exists();
       // true → 422 (CYCLE_DETECTED)
       ```
     - **Kiểm tra độ sâu tối đa:**
       ```php
       $subtreeHeight = (int) DB::table('doc_folder_closures')
           ->where('ancestor_id', $source->id)
           ->max('depth');
       $newSourceDepth = $targetParent ? $targetParent->depth + 1 : 0;
       // Nếu $newSourceDepth + $subtreeHeight > max_depth → 422 (MAX_DEPTH_EXCEEDED)
       ```
     - **Kiểm tra trùng tên ở đích:** kiểm tra unique `(target_parent_scope_key, source.normalized_name, 'active')` → trùng trả `422` (`NAME_CONFLICT`).
  5. **Kiểm tra thay đổi ACL (`DOC-MF-01` nhánh ngoại lệ + `DOC-RQ-CORE-01`):**
     - Gọi `FolderAclService::diffAclOnMove($source, $targetParent)` (TV4).
     - Nếu `acl_diff.is_sensitive === true`:
       - Nếu request **chưa** có `confirm_acl_change === true`, hoặc `reason` rỗng, hoặc actor không có quyền `documents.folder.override_acl` → trả **`409` (`ACL_CONFIRMATION_REQUIRED`)** kèm tóm tắt cảnh báo (không tự move, không tự mở quyền!).
       - *Lưu ý `DOC-RQ-CORE-01`:* di chuyển **không** tự thêm bản ghi `doc_acls` để "mở rộng quyền ngầm"; nếu `source.inherit_acl = true`, việc kế thừa quyền mới chỉ được thực hiện sau khi người có quyền xác nhận rõ ràng (hoặc giữ cơ chế cắt kế thừa theo chính sách G0-DOC-04/05 đã chốt!).
  6. **Cập nhật Closure Table nguyên tử:**
     - Lấy tập `subtreeIds` = mọi `descendant_id` có `ancestor_id = $source->id`.
     - Lấy tập `oldAncestorIds` = mọi `ancestor_id` của `$source->id` có `depth >= 1`.
     - **Bước 6a (xóa đường nối cũ từ tổ tiên cũ vào subtree):**
       `DELETE FROM doc_folder_closures WHERE ancestor_id IN ($oldAncestorIds) AND descendant_id IN ($subtreeIds)` (thực hiện qua Query Builder `whereIn`, chunk nếu subtree lớn).
     - **Bước 6b (chèn đường nối mới từ tổ tiên đích vào subtree):**
       Nếu `$targetParent !== null`: với mỗi `(anc, d_anc)` là tổ tiên của `$targetParent` (kể cả chính `$targetParent` có `d_anc = 0`) và mỗi `(desc, d_desc)` thuộc subtree của `$source` (kể cả `$source` có `d_desc = 0`), chèn `(anc, desc, d_anc + 1 + d_desc)` theo batch.
     - *Kiểm chứng toán học:* cặp nội bộ trong subtree (`ancestor ∈ subtree`, `descendant ∈ subtree`) hoàn toàn giữ nguyên; không có đường nào từ tổ tiên cũ còn sót; mọi nút trong subtree nhận đúng tổ tiên mới và `depth` mới.
  7. **Cập nhật `doc_folders`:**
     - Đổi `parent_id`, `parent_scope_key`, `depth = $newSourceDepth`, `revision + 1`, `tree_version + 1`, `updated_by` trên `$source`.
     - Cập nhật `depth = depth + $depthDelta` và `tree_version = tree_version + 1` cho các nút con còn lại trong `$subtreeIds` (loại trừ `$source`).
     - Tăng `doc_tree_locks.lock_epoch`.
  8. **Vô hiệu hóa AI proposals cũ:**
     - Đánh dấu `expired` (`error_code = 'tree_changed'`) mọi `doc_ai_proposals` ở trạng thái `queued`/`running`/`proposed` có `suggested_folder_id` thuộc `$subtreeIds` hoặc tài liệu nằm trong `$subtreeIds` (Tuần 4–5).
  9. **Ghi audit:** chèn `doc_folder_events` (`folder.moved`, và `acl.confirmed_on_move` nếu có xác nhận thay đổi quyền nhạy cảm) kèm `before_state`, `after_state`, `reason`.

### 4.6. Di chuyển tài liệu (`moveDocument`)
- Kiểm tra quyền đọc/move ở nguồn và đích, `status === active` ở cả tài liệu và thư mục đích, `document.revision === expected_revision`.
- Không tạo cycle (tài liệu là lá), nhưng **vẫn bắt buộc** kiểm tra ACL diff trước/sau giống mục 4.5 bước 5, cập nhật `folder_id` + `revision + 1`, đánh dấu `expired` các AI proposal cũ của tài liệu, ghi `doc_folder_events` (`document.moved`).

---

## 5. Phòng chống lộ dữ liệu khi đọc cây (`DOC-AC-04`)

- Mọi truy vấn hiển thị cây, breadcrumb, đếm thư mục con và preview move phải lọc qua **scope ACL** ngay tại SQL/Query Builder (không lấy hết rồi lọc bằng PHP).
- **Tránh lộ tên thư mục cha không có quyền (Ancestor leak):** nếu user được chia sẻ trực tiếp một thư mục con `C` nhưng không có quyền đọc thư mục cha `A/B`, breadcrumb chỉ hiển thị `"Khu vực chia sẻ / C"` (không lộ tên `A` hay `B`).
- **Chặn IDOR:** đổi `{folder}` hoặc `{document}` trên URL sang ID của đơn vị/người khác → trả `403` hoặc `404` thống nhất (tránh dò tồn tại ID: khuyến nghị trả `404` cho resource ngoài phạm vi đọc, `403` khi user thấy resource nhưng thiếu quyền hành động như `move`).

---

## 6. Wireframe UI (tối giản cho Tuần 2–3)

```text
+------------------------------------------------------------------------------------------------+
| ERP.Core  >  Tài liệu (/modules/documents/tree)                         [+ Tạo thư mục] [Lọc]  |
+---------------------------+--------------------------------------------------------------------+
| CÂY THƯ MỤC (Lazy Load)   | Breadcrumb: Gốc / Kế toán / Năm 2026                               |
|                           | Trạng thái: Đang dùng (active)   | Phiên bản: rev 3 | tree v5      |
| v [📁] Kế toán            |--------------------------------------------------------------------|
|   > [📁] Hóa đơn          | [Đổi tên]  [Di chuyển...]  [Lịch sử]  [Gợi ý phân loại AI (W4-5)]  |
|   v [📁] Năm 2026         |--------------------------------------------------------------------|
|       [📁] Quý 1          | Loại     | Tên                  | Phiên bản | Quyền  | Thao tác   |
| > [📁] Nhân sự            | Thư mục  | Quý 1                | rev 1     | Kế thừa| Đổi tên|Move|
| > [📁] Mua hàng           | Tài liệu | HD_001.pdf           | v2 (TV3)  | Đọc/Sửa| Di chuyển  |
|                           | (Chỉ hiển thị mục được phép truy cập — DOC-AC-04)                  |
+---------------------------+--------------------------------------------------------------------+
```

**Modal Di chuyển 2 bước:**
```text
+-----------------------------------------------------------------------+
| Di chuyển: "Năm 2026" (rev 3)                                     [X] |
+-----------------------------------------------------------------------+
| 1. Chọn thư mục đích: [ Gốc / Tài chính v ]                           |
|    [Xem trước ảnh hưởng (Preview)]                                    |
|-----------------------------------------------------------------------|
| 2. Kết quả xem trước:                                                 |
|    • Đường dẫn cũ: Gốc / Kế toán / Năm 2026                           |
|    • Đường dẫn mới: Gốc / Tài chính / Năm 2026                        |
|    • Độ sâu sau chuyển: 3 / 16   | Vòng lặp: Không   | Trùng tên: Không|
|    [!] Cảnh báo thay đổi quyền nhạy cảm:                              |
|        Nhóm người đọc tăng thêm so với thư mục nguồn.                 |
|        [ ] Tôi xác nhận có thẩm quyền áp dụng thay đổi quyền này.     |
|        Lý do (bắt buộc): [________________________________________]   |
|                                         [Hủy]  [Xác nhận di chuyển]   |
+-----------------------------------------------------------------------+
```

---

## 7. Cấu trúc thư mục dự kiến cho Tuần 2–3 (không tạo ở Tuần 1)

```text
Modules/Documents/
├── Config/
│   ├── config.php              # Giữ nguyên metadata hiện có
│   └── options.php             # max_depth, max_name_length, page_size, default_scope_key
├── Providers/
│   └── ModuleServiceProvider.php  # loadViewsFrom, loadMigrationsFrom, mergeConfigFrom, routes
├── Database/
│   ├── Migrations/             # Tạo doc_tree_locks, doc_folders, doc_folder_closures, doc_folder_events
│   └── Seeders/
│       └── DocumentsPermissionSeeder.php
├── Enums/                      # FolderStatus.php, FolderEventAction.php
├── Models/                     # Folder.php, FolderClosure.php, FolderEvent.php
├── Services/                   # FolderNameNormalizer.php, FolderTreeService.php, FolderMoveService.php
├── Http/
│   ├── Controllers/            # FolderTreeController.php, FolderMoveController.php
│   └── Requests/               # CreateFolderRequest.php, UpdateFolderRequest.php, MoveFolderRequest.php
├── Routes/web.php              # Bổ sung route cây thư mục; GIỮ NGUYÊN ExampleRoutes::register(...)
├── Resources/views/tree/       # Blade UI cây thư mục & modal move
└── Tests/                      # Unit & Feature tests ánh xạ bảng mục 8
```

---

## 8. Ma trận kiểm thử thiết kế (`DOC-AC-01`, `DOC-RQ-CORE-01`, `DOC-AC-04`)

| Mã TC | Kịch bản kiểm thử | Đầu vào / Điều kiện | Kết quả mong đợi | Truy vết |
| --- | --- | --- | --- | --- |
| TC-TREE-01 | Tạo thư mục gốc & con hợp lệ | Tên hợp lệ, `idempotency_key` mới | Tạo dòng `doc_folders`, đủ closure rows, `depth` đúng, có audit `folder.created` | DOC-MF-01 |
| TC-TREE-02 | Tạo trùng tên khác hoa/thường ở gốc | Đã có `"Hóa đơn"`, tạo `"hóa đơn"` cùng `scope_key` | Trả `422` (`NAME_CONFLICT`) trên cả MySQL, PostgreSQL, SQL Server | DOC-MF-01, khả chuyển |
| TC-TREE-03 | Tên dài / ký tự nguy hiểm | Tên 181 ký tự, `"a/b"`, `".."`, `"<script>"` | Bị từ chối `422` (riêng `<script>` nếu cho phép thì escape an toàn ở UI, không thực thi JS) | NFR Bảo mật |
| TC-TREE-04 | Vượt độ sâu tối đa | `parent.depth = max_depth` hoặc move subtree làm `newDepth + height > max_depth` | Trả `422` (`MAX_DEPTH_EXCEEDED`), dữ liệu không đổi | NFR Cây sâu |
| TC-TREE-05 | Tự di chuyển vào chính nó | `move(F1 → F1)` | Trả `422` (`CANNOT_MOVE_INTO_SELF`) | DOC-AC-01 |
| TC-TREE-06 | Di chuyển vào nhánh con | `F1 → F2 → F3`, gọi `move(F1 → F3)` | Trả `422` (`CYCLE_DETECTED`), closure không đổi | DOC-AC-01 |
| TC-TREE-07 | Hai move đồng thời ngược chiều | A gọi `move(F1 → F2)`, B gọi `move(F2 → F1)` cùng lúc | Chỉ 1 thành công, giao dịch còn lại nhận `409`/`422`; không tồn tại cycle trong DB | DOC-RQ-CORE-01, Toàn vẹn |
| TC-TREE-08 | Cập nhật/move với `revision` cũ | 2 tab mở `rev 2`, tab 1 move lên `rev 3`, tab 2 gửi `rev 2` | Tab 2 nhận `409 Conflict`, không ghi đè | Toàn vẹn |
| TC-TREE-09 | Retry cùng `idempotency_key` | Gửi lại y hệt payload / gửi khác payload | Payload giống: trả kết quả cũ, không tạo event trùng; khác payload: `409` | Toàn vẹn |
| TC-TREE-10 | Di chuyển ngoài quyền nguồn/đích | User chỉ đọc nguồn hoặc không có quyền đích | Trả `403`/`404`, không lộ tên thư mục đích | DOC-MF-01, DOC-AC-04 |
| TC-TREE-11 | Di chuyển làm thay đổi ACL nhạy cảm | Đích có tập quyền rộng hơn nguồn; gửi không có xác nhận | Trả `409` (`ACL_CONFIRMATION_REQUIRED`); khi có quyền + xác nhận + lý do mới move và ghi `acl.confirmed_on_move` | DOC-MF-01, DOC-RQ-CORE-01 |
| TC-TREE-12 | Chống lộ tên cây ngoài quyền | User có quyền đọc `A/B/C` nhưng không có quyền `A`, `B` | API cây & breadcrumb không trả tên `A`, `B` | DOC-AC-04 |
| TC-TREE-13 | Tắt module ở runtime | Super Admin tắt `Documents` trong `system_modules` | Mọi endpoint `/modules/documents/*` trả `404` | DOC-FR/NFR, EnsureModuleIsActive |
| TC-TREE-14 | Move làm hết hạn đề nghị AI | Có `doc_ai_proposals` đang `proposed`/`queued` trên subtree bị move | Sau move, proposal chuyển sang `expired` (`error_code = 'tree_changed'`) | DOC-MF-06, DOC-RQ-CORE-01 |
