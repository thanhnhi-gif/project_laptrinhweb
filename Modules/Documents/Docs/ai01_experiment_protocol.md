# Giao thức thực nghiệm (G0 Draft) — `DOC-AI-01`

> **Trạng thái:** Dự thảo cổng **G0** lập tại Tuần 1 để kiểm tra tính khả thi dữ liệu, khóa quy ước đánh giá và chuẩn bị cho Tuần 4–5 (huấn luyện, đánh giá và tích hợp).
> **Cảnh báo:** Chưa tải dữ liệu, chưa có checkpoint, chưa có kết quả đo. Các ngưỡng bên dưới là **tiêu chuẩn đề bài** từ [AI_REQUIREMENTS_STANDARD.md](../../../AI_REQUIREMENTS_STANDARD.md) và [Modules/Documents/REQUIREMENTS.md](../REQUIREMENTS.md) mục 13.1 — chỉ được thay đổi qua phê duyệt G0 **trước khi train**, không tự hạ sau khi mở test.

---

## 1. Định nghĩa bài toán (`EXP-01`)

- **Mã yêu cầu:** `DOC-FR-06` → `DOC-MF-06` → `DOC-AC-06` (`DOC-AI-01-RQ-01..10`).
- **Câu hỏi nghiệp vụ:** Từ văn bản/layout của một phiên bản tài liệu đã parse và cây thư mục được phép quản lý, hệ thống có thể phân loại loại tài liệu và đề xuất thư mục đích hợp lệ (hoặc `unknown`/từ chối khi không đủ căn cứ) mà **không** tự thay đổi ACL hay tự di chuyển khi chưa có xác nhận người dùng hay không?
- **Đơn vị dự đoán:** 1 phiên bản tài liệu (`document_id`, `version_id`, `sha256`).
- **Input tại thời điểm cutoff (`input_snapshot`):**
  - Nội dung đã parse (`markdown_sanitized` / text), thông tin layout/tiêu đề/trang (nếu có) và cảnh báo chất lượng parser (`parse_status`, OCR warning) từ TV2.
  - Phiên bản taxonomy loại tài liệu (`taxonomy_version`) và danh sách thư mục ứng viên hợp lệ trong phạm vi quản lý của requester tại `tree_version` (đã lọc quyền qua `FolderAclService` của TV4!).
  - **Chống leakage cutoff:** không dùng tên thư mục đích thật, lịch sử di chuyển sau thời điểm dự đoán, hoặc nhãn được suy từ output của model khác.
- **Output cấu trúc (`DOC-AI-01-RQ-04`):**
  - `predicted_doc_type` (hoặc `unknown`)
  - `folder_candidates` (top-k `folder_id` hợp lệ trong pool được phép, kèm điểm tin cậy đã hiệu chuẩn)
  - `confidence` / `uncertainty`
  - `source_spans` (bằng chứng đoạn trích văn bản/trang làm căn cứ)
  - `status` (`proposed` \| `abstained` \| `failed` \| `expired`) + `unknown_reason`
  - Metadata truy vết bắt buộc: `input_snapshot_hash`, `cutoff_at`, `model_version`, `checkpoint_sha256`, `taxonomy_version`, `tree_version`.

---

## 2. Kế hoạch dữ liệu & kiểm tra khả thi (`DATA-01..04`)

### 2.1. Ngưỡng sàn bắt buộc (`DATA-04` — nhóm Classification)
- **Tối thiểu 2.000 đối tượng độc lập.**
- Đa lớp: **≥ 100 đối tượng mỗi lớp nghiệp vụ** trong tổng tập dữ liệu, **≥ 30 đối tượng mỗi lớp trong tập test**.
- Bắt buộc có lớp **`unknown` / OOD** (tài liệu ngoài taxonomy, nhiều loại lẫn lộn, hoặc scan không đủ chữ).

### 2.2. Nguồn dữ liệu ứng viên để thẩm định ở G0
> *Lưu ý:* chưa có dữ liệu nào được tải hoặc xác minh checksum. TV1 & nhóm phải rà soát điều khoản giấy phép trực tiếp từ trang nguồn trước khi chốt manifest `DATA-01`.

| Nguồn ứng viên | Quy mô & nội dung | Ghi chú giấy phép / giới hạn | Cách mapping sang ERP (cần chốt G0) |
| --- | --- | --- | --- |
| **RVL-CDIP** (`chainyo/rvl-cdip` hoặc nguồn IIT-CDIP gốc) | 400.000 ảnh tài liệu scan xám, 16 lớp (25.000/lớp): *invoice, form, letter, memo, budget, specification, resume, email, presentation, report...* | Nguồn gốc từ kho công khai IIT-CDIP / LTDL; thường dùng cho **nghiên cứu & giáo dục phi thương mại**. Cần kiểm tra lại dataset card & điều khoản trước khi dùng. | Có thể lấy tập con mẫu độc lập (chạy OCR **nội bộ**, không gọi API ngoài!) và ánh xạ lớp *invoice/budget/memo/form/letter/report/resume* sang taxonomy ERP; thêm nhóm tài liệu ngoài ERP làm `unknown`. |
| **Dữ liệu tài liệu doanh nghiệp tự thu thập có phép / ẩn danh** *(nếu nhóm có nguồn)* | Hóa đơn, đơn mua hàng (PO), hợp đồng, biên bản tiếng Việt | Không đưa PII/tài liệu khách hàng thật lên repo Git; cần consent & ghi nguồn trong manifest. | Khớp trực tiếp ngôn ngữ tiếng Việt và ngữ cảnh *nhầm hóa đơn–đơn mua* (`DOC-AI-01-RQ-05`). |
| **`AyoubChLin/Company-document-dataset-v2` / `northwind_PurchaseOrders`** | PDF doanh nghiệp born-digital tổng hợp từ Northwind/AdventureWorks (gồm *invoice, credit note, GRN, PO...*). | Dataset v2 ghi **Apache 2.0** (kiểm tra lại card của từng repo con trước khi dùng). | **Cảnh báo `DATA-01`:** vì là dữ liệu *tổng hợp*, **chỉ được dùng bổ sung train / stress test / fixture**, **không** được dùng làm toàn bộ tập test cuối để tuyên bố đạt nghiệp vụ! |

> **Quyết định cần chốt tại G0:** nếu nhóm không có đủ tài liệu tiếng Việt thật/benchmark hợp pháp cho toàn bộ lớp ERP mục tiêu, phải chốt rõ phạm vi ngôn ngữ/nguồn dữ liệu và lập kế hoạch bổ sung (ví dụ test slice riêng cho tài liệu thật/RVL-CDIP OCR nội bộ vs slice tiếng Việt) bằng văn bản **trước khi train**. Không dựng test ngẫu nhiên để đạt số lượng.

### 2.3. Hướng dẫn nhãn & agreement (`DATA-02`)
- Trước G1, xuất bản `labeling_guide.md` định nghĩa rõ từng `doc_type`, quy tắc mapping `doc_type → folder`, tiêu chí gán `unknown` (ít chữ, scan hỏng, nhiều loại ngang nhau không xác định được loại chính).
- Tối thiểu **20% mẫu kiểm tra** có **2 thành viên gán nhãn độc lập**; đo agreement (ví dụ Cohen's kappa), giải quyết bất đồng và khóa nhãn tập test. Không dùng nhãn do model sinh mà chưa được con người kiểm tra làm ground truth.

### 2.4. Chia dữ liệu chống rò rỉ (`DATA-03`)
- Tỷ lệ mặc định: **70% train / 15% validation / 15% test** (khóa hash danh sách ID từng split vào `split_hashes.json` trước khi train).
- **Group split theo đối tượng gốc & SHA-256 hash:** mọi bản scan biến thể, bản dịch/paraphrase hoặc file đổi tên cùng nguồn phải nằm trọn trong **một** split.
- Tách split **trước** khi augment dữ liệu, oversampling, học vectorizer TF-IDF, chọn vocabulary hay calibration.
- Tập **test cuối** chỉ mở 1 lần sau khi cấu hình, hyperparameters, checkpoint và ngưỡng reject đã khóa trên validation.

---

## 3. Baseline, mô hình đề xuất & Ablation (`EXP-02`, `EXP-03`)

### 3.1. Hai baseline bắt buộc (cùng split, input, candidate pool & ngân sách tuning công bố)
1. **Baseline 1 (Rule):** Keyword/template rules (từ điển từ khóa + cấu trúc tiêu đề → `doc_type` → folder mặc định; không khớp thì `unknown`).
2. **Baseline 2 (Statistical):** `TF-IDF` (word + char n-grams) + classifier tuyến tính (ví dụ Logistic Regression / Linear SVM có calibration).

### 3.2. Phương pháp đề xuất (tự huấn luyện / fine-tune nội bộ — `DOC-AI-01-RQ-02`)
- **Kiến trúc:** **Hierarchical classifier** gồm 2 đầu/tầng có liên kết:
  - Tầng 1: dự đoán phân bố xác suất loại tài liệu `doc_type` (kèm lớp `unknown` hoặc năng lượng/confidence rejection).
  - Tầng 2: dự đoán phân phối/điểm xếp hạng thư mục đích `folder_id` dựa trên biểu diễn tài liệu + đặc trưng loại tài liệu dự đoán + thông tin thư mục ứng viên (tên chuẩn hóa/`doc_type_hint`) — giúp xử lý tốt trường hợp **taxonomy mới hoặc folder đổi tên** (tách mapping khỏi ID cứng!).
- **Backbone ứng viên (cần chốt ở G0 theo phần cứng & ngôn ngữ dataset):** một encoder mã nguồn mở có giấy phép phù hợp (ví dụ DeBERTa/DistilBERT/XLM-RoBERTa/PhoBERT — ghi rõ tên, phiên bản, license, checksum, số tham số đóng băng vs tham số học khi khóa protocol).
- **Hiệu chuẩn & ngưỡng từ chối (`abstain`):** áp dụng temperature scaling (hoặc tương đương) học trên validation set, chọn ngưỡng reject `τ` trên validation để cân bằng coverage và precision/F1.
- **Tái lập:** nộp train code (chạy bằng lệnh CLI, notebook chỉ là phụ), file config, **3 seed** cố định, objective/loss, phiên bản thư viện, `checkpoint_sha256` (trọng số lớn lưu ngoài Git!).

### 3.3. Hai ablation tối thiểu có lý do (`EXP-03`)
1. **Ablation A (Flat vs Hierarchical):** tắt tầng phân loại phân cấp (chỉ dự đoán phẳng 1 bước trực tiếp `folder` hoặc bỏ feature tầng loại tài liệu) để chứng minh đóng góp của cấu trúc phân tầng.
2. **Ablation B (Without calibration / reject threshold hoặc without layout features):** bỏ ngưỡng reject/calibration (hoặc bỏ đặc trưng vị trí/tiêu đề/layout) để đo tác động lên ECE, `unknown` slice và lỗi trên tài liệu scan hỏng/đa loại.

*(Có thể bổ sung Ablation C: đóng băng encoder vs fine-tune tham số để chứng minh giá trị của việc tự học.)*

---

## 4. Metric, ngưỡng chất lượng & phân tích lỗi (`EXP-04`)

| Metric | Ngưỡng đề bài (nhóm Classification) | Ghi chú |
| --- | --- | --- |
| **Macro-F1 (metric chính)** | **≥ 0,75** | Cải thiện **≥ 5 điểm phần trăm** so với baseline mạnh nhất đã khóa |
| **Recall từng lớp nghiệp vụ** | **≥ 0,60** | Báo cáo riêng từng lớp, không lấy trung bình che lớp kém |
| **PR-AUC** | Báo cáo bắt buộc | Cho lớp hiếm / `unknown` |
| **ECE (Expected Calibration Error)** | **≤ 0,10** | Ghi rõ số bin cố định trước khi evaluate; kèm Brier score |
| **Coverage khi abstain** | Báo cáo bắt buộc | Không đạt bằng cách từ chối quá nhiều input hợp lệ |
| **CI 95% & độ ổn định** | Bootstrap theo đơn vị độc lập; **3 seed** | Báo cáo cả CI của chênh lệch so với baseline mạnh nhất |

- **Báo cáo slice bắt buộc:** lớp hiếm, `unknown`/OOD, cold-start (folder mới/đổi tên), thiếu dữ liệu/scan lỗi, file chứa nhiều loại, cặp dễ nhầm **hóa đơn ↔ đơn mua**.
- **Phân tích lỗi:** lập danh sách tối thiểu **20 lỗi thực** (input ID, dự đoán, ground truth, giả thuyết nguyên nhân, phạm vi ảnh hưởng, hướng xử lý), tách riêng lỗi dev với test cuối.

---

## 5. Năm ca khó bắt buộc & ca kết hợp (`DOC-AI-01-RQ-05`)

Cần chuẩn bị dữ liệu và kết quả mong đợi cho **từng ca đơn lẻ** và **ít nhất 2 ca xuất hiện đồng thời**:
1. File chứa nhiều loại tài liệu (ví dụ PDF gộp cả hóa đơn + phiếu giao hàng).
2. Scan lỗi / ít chữ / ký hiệu OCR hỏng.
3. Thư mục đích bị đổi tên (không được phụ thuộc cứng vào chuỗi tên cũ).
4. Nhầm lẫn hóa đơn ↔ đơn mua hàng (PO).
5. Không có quyền thư mục đích (không được đề xuất/lộ tên thư mục ngoài quyền; trả cảnh báo hoặc `abstained`/candidate hợp lệ khác).
- **Ví dụ tổ hợp 2 ca khó đồng thời:** (a) *scan lỗi + nhầm hóa đơn/đơn mua*, (b) *file đa loại + không có quyền thư mục đích*.

---

## 6. Ràng buộc chạy nội bộ, vận hành & tích hợp (`SYS-01..05`, `LOCAL-01..03`)

- **Cấm tuyệt đối API bên thứ ba:** train, OCR chuẩn bị dữ liệu (khi chạy hệ thống), inference, evaluate, verifier, telemetry và fallback đều phải chạy **nội bộ trên máy/Docker của nhóm**. Không dùng OpenAI, Gemini hay cloud OCR/embedding API.
- **Bằng chứng offline (`LOCAL-03`):** Tuần 5–6 phải chạy kiểm thử với Internet bị chặn (allowlist nội bộ + deny-egress), nộp cấu hình network/logs và kiểm chứng redirect/URL ngoài bị chặn.
- **Vòng đời dự đoán (`SYS-01`):** `requested → queued → running → proposed / abstained / failed → accepted / rejected / expired`.
- **Tích hợp nghiệp vụ (`DOC-MF-01/02/06`):**
  - Chạy qua database queue riêng (dự kiến `documents-ai`, khai báo worker trong `docker-compose.yml` ở Tuần 4).
  - Kiểm tra quyền 3 thời điểm: lúc tạo job, trong worker trước khi chạy model, và trước khi hiển thị/chấp nhận đề nghị.
  - Khi nguồn đổi version, ACL đổi, hoặc `tree_version` đổi (do TV1 move/đổi tên) → đề nghị cũ chuyển **`expired`**, không áp lên bản mới.
  - Model down/timeout/OOM → job `failed` có mã theo dõi; **quản lý cây thư mục và upload thủ công vẫn chạy bình thường**.
  - **Không** tự di chuyển hoặc tự đổi ACL. Khi user bấm chấp nhận, đi qua `FolderMoveService` (đủ bước preview/kiểm tra `revision`/xác nhận ACL nhạy cảm/idempotency).
- **Bộ test tích hợp Tuần 6 (`SYS-05`):** tối thiểu **30 ca** bao gồm happy path, thiếu dữ liệu, OOD/cold-start, mâu thuẫn, confidence thấp/abstain, không quyền, nguồn đổi version/folder bị move, retry trùng, model down/timeout và người dùng từ chối (kèm kiểm thử 1 & 5 job đồng thời, đo p50/p95 queue wait & inference riêng, RAM/VRAM/CPU).

---

## 7. Ngân sách phần cứng & các mục cần khóa ở G0

| Mục | Giá trị tạm / Cần điền | Trạng thái |
| --- | --- | --- |
| Cấu hình máy train (CPU/GPU/VRAM/RAM) | i5 13500HX/RTX4050Laptop/6GB/16GB | Chờ G0 |
| Cấu hình container inference nội bộ (budget latency, RAM) | *Đề xuất ghi p50/p95 sau benchmark; không ép cứng 5s nếu model chạy CPU* | Chờ G0 |
| Nguồn dữ liệu chính thức + checksum + giấy phép | *Chốt sau khi thẩm định RVL-CDIP / nguồn thật tiếng Việt* | Chờ G0 |
| Taxonomy & số lớp nghiệp vụ chính thức | *Chốt cùng Leader/chủ nghiệp vụ* | Chờ G0 |
| Backbone cụ thể & license | *Chốt khớp ngôn ngữ dữ liệu & phần cứng* | Chờ G0 |
| Số bin ECE & danh sách 3 random seeds | *Đề xuất: 10 hoặc 15 bins (equal-width), seeds `[42, 123, 2026]`* | Chờ G0 |
| Người duyệt G0 | *Leader / giảng viên hướng dẫn* | Chờ G0 |
