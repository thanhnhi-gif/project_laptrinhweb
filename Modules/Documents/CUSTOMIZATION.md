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
