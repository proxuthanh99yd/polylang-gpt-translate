✅ CHECKLIST ĐẦU RA CHUẨN – PHP FILE
1️⃣ KIẾN TRÚC & TRÁCH NHIỆM

File chỉ có 1 trách nhiệm chính

Tên file phản ánh đúng trách nhiệm (_\_Handler, _\_Updater, \*\_Strategy)

Không xử lý nhiều nghiệp vụ không liên quan trong cùng file

Không chứa logic điều phối + xử lý nghiệp vụ cùng lúc

2️⃣ CLASS / FUNCTION DESIGN

Mỗi class có một public entry point

Method public ≤ 2

Không có method dài quá 50–70 dòng

Không có method lồng if / foreach quá 2 cấp

Không có method “đa năng” xử lý nhiều case

3️⃣ IF / ELSE & FLOW CONTROL

Không dùng if/elseif để phân loại nghiệp vụ

if chỉ dùng cho:

guard clause

validation

early return

Không có switch xử lý field type / trạng thái

Không có logic ẩn trong else

4️⃣ INPUT / OUTPUT

Mỗi method nhận 1 input chính (object / DTO / context)

Không truyền hơn 3 tham số

Input được validate ở đầu method

Method return rõ ràng (void, bool, array, object)

5️⃣ DATA FLOW & SIDE EFFECT

Biết rõ file này ghi dữ liệu ở đâu

Không ghi dữ liệu ngoài phạm vi trách nhiệm

Không thao tác global state nếu không bắt buộc

Side effect (meta update, hook, cache) nằm ở cuối flow

6️⃣ ACF / WORDPRESS API USAGE

Ưu tiên acf_update_value() thay vì update_post_meta()

Không build meta key inline

Không đọc / ghi $\_POST, $\_GET trực tiếp

Không gọi ACF API trong vòng lặp sâu nếu không cần

7️⃣ SEAMLESS / STRATEGY / CONFIG

Không kiểm tra config bằng if rải rác

Các khác biệt hành vi dùng strategy / resolver

Không hard-code behaviour theo field type

8️⃣ DEPENDENCY & COUPLING

Không phụ thuộc class không cần thiết

Dependency rõ ràng qua constructor hoặc static map

Không gọi class “xa” trong namespace nếu không hợp lý

Không tạo object mới trong loop

9️⃣ ERROR HANDLING & SAFETY

Có guard cho dữ liệu thiếu / sai

Không để PHP Notice / Warning

Không dùng biến chưa được define

Không rely vào isset thay cho validation

🔟 LOGGING & DEBUG

Không error_log() trong logic lõi

Log (nếu có) nằm ở:

entry point

hook manager

Log không ảnh hưởng flow xử lý

1️⃣1️⃣ TESTABILITY

Có thể test từng class độc lập

Không phụ thuộc trạng thái bên ngoài

Không cần bật debug mới hiểu code

Có thể mock input dễ dàng

1️⃣2️⃣ PERFORMANCE

Không query DB trong nested loop

Không gọi API nặng nhiều lần

Không clear cache nhiều hơn cần thiết

Không xử lý dữ liệu thừa

1️⃣3️⃣ READABILITY

Đọc file từ trên xuống hiểu được flow

Không cần comment giải thích logic rối

Tên biến / method tự mô tả

Indent rõ, brace khớp

1️⃣4️⃣ CLEAN CODE RULES

Không duplicate logic

Không magic string / magic array

Không hard-code list type ở nhiều nơi

Không comment-out code chết

1️⃣5️⃣ WORDPRESS PLUGIN STANDARDS

Có namespace

Có guard ABSPATH

Không pollute global scope

Không define function trùng tên

🧠 CÂU HỎI TỰ KIỂM (QUAN TRỌNG)

Trước khi commit, tự hỏi:

❓ File này có thể xóa 50% code mà không đổi hành vi không?

❓ Nếu thêm 1 field type mới → có cần sửa file này không?

❓ Nếu tắt log → code còn dễ hiểu không?

❓ Có đoạn nào “chỉ mình hiểu” không?

Nếu có ≥ 1 câu trả lời là “có” → file chưa đạt chuẩn
