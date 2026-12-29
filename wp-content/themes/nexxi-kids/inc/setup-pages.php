<?php
/**
 * Content pages the theme links to (header, footer, account, Studio):
 * Giới thiệu, Liên hệ, Đổi trả, Vận chuyển, Chính sách bảo mật & quyền riêng tư,
 * Điều khoản sử dụng, Yêu thích.
 *
 * Runs once per version in wp-admin and ONLY creates pages whose slug does
 * not exist yet (any status, including drafts and trash). Existing pages are
 * never modified, except one-time explicit legal migration hooks.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

const NEXXI_KIDS_PAGES_VERSION = '7';

function nexxi_kids_default_pages() {
	$email = function_exists( 'nexxi_kids_setting' ) ? nexxi_kids_setting( 'nexxi_kids_email' ) : 'nexxivinhomes@gmail.com';
	if ( '' === trim( (string) $email ) ) {
		$email = 'nexxivinhomes@gmail.com';
	}
	$email_esc = esc_html( $email );

	return array(
		'gioi-thieu' => array(
			'title'   => 'Giới Thiệu NEXXI Kids',
			'content' => '<h2>Câu chuyện bắt đầu từ chiếc áo đầu tiên của con</h2>
<p><strong>Giới thiệu NEXXI Kids</strong> bắt đầu từ mong muốn rất giản dị của những người làm cha mẹ: tìm được bộ quần áo vừa xinh xắn, vừa êm dịu cho làn da non nớt của bé. Là thương hiệu thời trang trẻ em nội địa Việt Nam mang cảm hứng Hàn Quốc, chúng tôi tuyển chọn kỹ các dòng vải cotton co giãn 4 chiều, kate mềm nhẹ, đũi linen thoáng mát và thử nghiệm giặt thực tế trước khi đưa vào sản xuất.</p>

<h2>Điều NEXXI Kids luôn giữ gìn</h2>
<ul>
<li><strong>An toàn và êm dịu:</strong> Bề mặt vải mềm mịn, thoáng khí, nhuộm màu bền đẹp và thân thiện khi bé mặc hằng ngày.</li>
<li><strong>Vừa vặn từng giai đoạn:</strong> Dải mã size từ 1 đến 16 được xây dựng theo phom dáng thực tế của trẻ em Việt Nam để ba mẹ dễ dàng chọn đồ cho bé đi học, đi chơi hay dự tiệc.</li>
<li><strong>Tận tâm sau bán hàng:</strong> Hỗ trợ <a href="/doi-tra/">đổi trả trong vòng 15 ngày</a> cùng chính sách <a href="/van-chuyen/">Freeship cho toàn bộ đơn hàng</a> trên phạm vi toàn quốc Việt Nam.</li>
</ul>

<h2>6 ưu đãi mua sắm chính thức tại website nexxi.vn</h2>
<p>Khi đặt mua trực tiếp trên website <strong>https://nexxi.vn</strong>, Quý phụ huynh và Đối tác được áp dụng đồng bộ 6 ưu đãi chính thức:</p>
<ul>
<li><strong>Giảm giá lên đến 40%</strong> theo chương trình niêm yết trên từng sản phẩm.</li>
<li><strong>Freeship cho toàn bộ đơn hàng</strong> giao nhận nội địa Việt Nam.</li>
<li><strong>Đổi trả trong vòng 15 ngày</strong> kể từ ngày nhận hàng.</li>
<li><strong>Mua 2 sản phẩm giảm thêm 5%.</strong></li>
<li><strong>Mua 3 sản phẩm giảm thêm 7%.</strong></li>
<li><strong>Mua 4 sản phẩm giảm thêm 10%.</strong></li>
</ul>
<p>Mời ba mẹ khám phá các bộ sưu tập đang mở bán tại <a href="/cua-hang/">cửa hàng NEXXI Kids</a>.</p>

<h2>Thông tin đơn vị chủ quản &amp; cam kết minh bạch pháp lý</h2>
<ul>
<li><strong>Đơn vị sở hữu và vận hành:</strong> HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</li>
<li><strong>Loại hình pháp lý:</strong> Hộ kinh doanh</li>
<li><strong>Mã số thuế (MST) / Mã số HKD:</strong> 079177011195</li>
<li><strong>Giấy chứng nhận ĐKHKD:</strong> Đăng ký lần đầu ngày <strong>27/04/2016</strong>; thay đổi lần thứ 2 ngày <strong>17/11/2026</strong></li>
<li><strong>Nơi cấp:</strong> Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</li>
<li><strong>Địa chỉ trụ sở chính:</strong> 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</li>
<li><strong>Phạm vi hoạt động:</strong> Bán hàng và giao nhận nội địa trong lãnh thổ Việt Nam</li>
<li><strong>Hotline / Zalo:</strong> 0942 958 091 (8h00 – 17h00 hằng ngày) | <strong>Email:</strong> ' . $email_esc . '</li>
<li><strong>Chứng nhận thông báo Bộ Công Thương:</strong> <a href="https://online.gov.vn/nen-tang/7e10ce7d-19e7-47bc-a785-5cf68d3a1247" target="_blank" rel="noopener noreferrer">Tra cứu hồ sơ website thương mại điện tử trên online.gov.vn</a></li>
</ul>
<p>Mọi hoạt động giao dịch và bảo vệ thông tin khách hàng trên website tuân thủ đầy đủ <a href="/dieu-khoan-su-dung/">Điều khoản sử dụng &amp; mua hàng</a> và <a href="/chinh-sach-bao-mat/">Chính sách bảo mật thông tin &amp; quyền riêng tư</a> theo pháp luật Việt Nam hiện hành.</p>
<blockquote><p>&ldquo;Mỗi đường may là một lời hứa nâng niu nụ cười của bé.&rdquo;</p></blockquote>',
		),
		'lien-he' => array(
			'title'   => 'Liên Hệ Với NEXXI',
			'content' => '<p>Quý phụ huynh và Đối tác cần <strong>liên hệ NEXXI Kids</strong> để tư vấn chọn mã size trang phục phù hợp, kiểm tra tình trạng đơn hàng, yêu cầu đổi trả trong vòng 15 ngày hoặc giải đáp quyền về dữ liệu cá nhân vui lòng liên hệ trực tiếp theo thông tin chính thức bên dưới.</p>

<h2>Thông tin đơn vị chủ quản &amp; kênh hỗ trợ chính thức</h2>
<ul>
<li><strong>Đơn vị vận hành:</strong> HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</li>
<li><strong>Mã số thuế (MST) / Mã số HKD:</strong> 079177011195</li>
<li><strong>Giấy chứng nhận ĐKHKD:</strong> Đăng ký lần đầu ngày <strong>27/04/2016</strong>; thay đổi lần thứ 2 ngày <strong>17/11/2026</strong></li>
<li><strong>Nơi cấp:</strong> Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</li>
<li><strong>Địa chỉ trụ sở:</strong> 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</li>
<li><strong>Phạm vi phục vụ:</strong> Bán hàng và giao nhận nội địa trong lãnh thổ Việt Nam</li>
<li><strong>Hotline / Zalo hỗ trợ:</strong> <strong>0942 958 091</strong> (8h00 – 17h00 hằng ngày)</li>
<li><strong>Email chăm sóc khách hàng &amp; dữ liệu cá nhân:</strong> <strong>' . $email_esc . '</strong></li>
<li><strong>Chứng nhận thông báo Bộ Công Thương:</strong> <a href="https://online.gov.vn/nen-tang/7e10ce7d-19e7-47bc-a785-5cf68d3a1247" target="_blank" rel="noopener noreferrer">Tra cứu trên Cổng thông tin điện tử Bộ Công Thương (online.gov.vn)</a></li>
</ul>
<p><strong>Lưu ý về bảo vệ thông tin khi gửi liên hệ:</strong> Biểu mẫu liên hệ yêu cầu xác nhận chủ động từ đủ 18 tuổi trở lên và đồng ý với Chính sách bảo mật trước khi gửi. Thông tin Quý khách cung cấp qua biểu mẫu liên hệ, Hotline/Zalo hoặc Email chỉ được sử dụng để phản hồi yêu cầu tư vấn mã size trang phục và hỗ trợ đơn hàng; Quý khách vui lòng không nhập thông tin nhạy cảm hoặc họ tên, ngày sinh của trẻ em. Mọi dữ liệu cá nhân được bảo vệ theo <a href="/chinh-sach-bao-mat/">Chính sách bảo mật thông tin &amp; quyền riêng tư</a> tuân thủ Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15.</p>

<h2>Câu hỏi thường gặp</h2>
<h3>Bao lâu thì tôi nhận được hàng?</h3>
<p>Đơn hàng nội địa giao dự kiến từ 1–2 ngày làm việc tại nội thành TP.HCM và 3–5 ngày làm việc tại các tỉnh thành khác trên toàn quốc. Website áp dụng <strong>Freeship cho toàn bộ đơn hàng</strong> (xem thêm <a href="/van-chuyen/">Chính sách vận chuyển</a>).</p>
<h3>Trang phục mặc chưa vừa mã size thì làm sao?</h3>
<p>Quý khách được hỗ trợ đổi mã size hoặc đổi mẫu trong vòng 15 ngày kể từ khi nhận hàng với sản phẩm còn nguyên tem mác, chưa qua giặt tẩy (xem chi tiết tại <a href="/doi-tra/">Chính sách đổi trả 15 ngày</a>).</p>
<h3>NEXXI có hỗ trợ kiểm hàng trước khi thanh toán không?</h3>
<p>Có, Quý khách được mở kiện hàng đồng kiểm đúng mẫu mã, đúng mã size và đủ số lượng trước khi thanh toán cho nhân viên giao hàng (COD).</p>
<h3>Website nexxi.vn hiện áp dụng những ưu đãi chính thức nào?</h3>
<p>Đơn hàng đặt mua trực tiếp tại <a href="/cua-hang/">cửa hàng NEXXI Kids</a> được áp dụng đồng bộ 6 ưu đãi chính thức: <strong>Giảm giá lên đến 40%</strong>, <strong>Freeship cho toàn bộ đơn hàng</strong>, <strong>Đổi trả trong vòng 15 ngày</strong>, <strong>Mua 2 sản phẩm giảm thêm 5%</strong>, <strong>Mua 3 sản phẩm giảm thêm 7%</strong> và <strong>Mua 4 sản phẩm giảm thêm 10%</strong>.</p>',
		),
		'doi-tra' => array(
			'title'   => 'Chính Sách Đổi Trả 15 Ngày',
			'content' => '<p><strong>Chính sách đổi trả 15 ngày</strong> tại NEXXI Kids (do <strong>HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</strong> vận hành tại Việt Nam) giúp ba mẹ an tâm khi đặt mua trang phục trẻ em trực tuyến. Kể từ ngày nhận hàng, Quý khách có trọn 15 ngày để đổi mã size hoặc đổi sang mẫu khác phù hợp.</p>
<p>Nếu sản phẩm nhận được phát sinh lỗi từ nhà sản xuất hoặc giao chưa đúng mẫu, đúng cỡ như mô tả, NEXXI hỗ trợ đổi sản phẩm mới hoặc hoàn tiền đầy đủ giá trị sản phẩm.</p>

<h2>1. Điều kiện áp dụng đổi trả trong vòng 15 ngày</h2>
<p>Để quá trình hỗ trợ diễn ra thuận tiện, sản phẩm gửi đổi cần đáp ứng các tiêu chí đơn giản sau:</p>
<ul>
<li><strong>Thời hạn áp dụng:</strong> Yêu cầu đổi trả được tiếp nhận trong vòng 15 ngày kể từ ngày đơn hàng giao thành công trong phạm vi nội địa Việt Nam.</li>
<li><strong>Tình trạng sản phẩm:</strong> Trang phục còn nguyên nhãn mác, chưa qua giặt ủi, chưa chỉnh sửa và không có mùi lạ hay vết bẩn.</li>
<li><strong>Thông tin xác nhận:</strong> Ba mẹ cung cấp số điện thoại đặt hàng, mã đơn hàng hoặc hình ảnh thực tế của sản phẩm khi phát sinh lỗi sản xuất.</li>
</ul>

<h2>2. Quy định chi phí vận chuyển và bảo toàn 6 ưu đãi chính thức</h2>
<p>Mọi chi phí phát sinh trong <strong>chính sách đổi trả 15 ngày</strong> được NEXXI phân định minh bạch theo từng trường hợp:</p>
<ul>
<li><strong>Lỗi sản xuất hoặc giao nhầm đơn:</strong> Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan chi trả toàn bộ phí vận chuyển hai chiều khi đổi mới hoặc hoàn tiền đầy đủ giá trị hàng hóa.</li>
<li><strong>Đổi size hoặc đổi mẫu theo nhu cầu:</strong> Ba mẹ dễ dàng đổi sang mã size khác trong bảng quy đổi kích cỡ của NEXXI. Tư vấn viên sẽ thông báo rõ mức phí gửi hàng trước khi xác nhận.</li>
<li><strong>Bảo toàn 6 ưu đãi chính thức trên website https://nexxi.vn:</strong> Đơn hàng trực tuyến áp dụng đồng bộ <strong>Giảm giá lên đến 40%</strong>, <strong>Freeship cho toàn bộ đơn hàng</strong>, <strong>Đổi trả trong vòng 15 ngày</strong>, <strong>Mua 2 sản phẩm giảm thêm 5%</strong>, <strong>Mua 3 sản phẩm giảm thêm 7%</strong> và <strong>Mua 4 sản phẩm giảm thêm 10%</strong>. Quyền lợi mức giảm theo số lượng vẫn được giữ nguyên khi đổi mã size trên cùng đơn hàng.</li>
</ul>

<h2>3. Quy trình đổi trả 4 bước đơn giản &amp; địa chỉ tiếp nhận</h2>
<ol>
<li><strong>Liên hệ hỗ trợ:</strong> Nhắn tin qua Hotline/Zalo <strong>0942 958 091</strong> (8h00 – 17h00), Email <strong>' . $email_esc . '</strong> hoặc gửi yêu cầu tại trang <a href="/lien-he/">Liên hệ NEXXI Kids</a>.</li>
<li><strong>Xác nhận sản phẩm đổi:</strong> Tư vấn viên kiểm tra tồn kho mã size mới phù hợp và hướng dẫn gửi hàng về địa chỉ tiếp nhận đổi trả chính thức của <strong>HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</strong> (MST / Mã số HKD: <strong>079177011195</strong>; ĐK lần đầu: <strong>27/04/2016</strong>, thay đổi lần thứ 2: <strong>17/11/2026</strong>; Nơi cấp: <strong>Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</strong>) tại: <strong>40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</strong>.</li>
<li><strong>Đóng gói gọn gàng:</strong> Ba mẹ đóng gói sản phẩm còn nguyên tem mác theo hướng dẫn của bộ phận chăm sóc khách hàng.</li>
<li><strong>Nhận hàng mới hoặc hoàn tiền:</strong> Thời gian giao hàng đổi mới dự kiến từ 1–2 ngày làm việc tại nội thành TP.HCM và 3–5 ngày làm việc tại các tỉnh thành khác trên toàn quốc (xem thêm <a href="/van-chuyen/">Chính sách vận chuyển</a>).</li>
</ol>

<h2>4. Quy định hoàn tiền &amp; bảo vệ thông tin tài khoản ngân hàng</h2>
<p>Trường hợp hoàn tiền do lỗi sản xuất hoặc hết mã size thay thế, bộ phận kế toán sẽ xử lý chuyển khoản ngân hàng minh bạch sau khi kho kiểm nhận hàng hoàn.</p>
<p><strong>Lưu ý bảo vệ dữ liệu cá nhân nhạy cảm:</strong> Thông tin tài khoản ngân hàng (số tài khoản, tên chủ tài khoản, tên ngân hàng) mà Quý khách cung cấp để nhận hoàn tiền thuộc nhóm <strong>dữ liệu cá nhân nhạy cảm theo Điều 4 Khoản 10 Nghị định số 356/2025/NĐ-CP</strong>. Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan chỉ sử dụng thông tin này cho mục đích đối soát, chuyển khoản hoàn tiền theo đúng yêu cầu của Quý khách, bảo mật nghiêm ngặt theo <a href="/chinh-sach-bao-mat/">Chính sách bảo mật thông tin &amp; quyền riêng tư</a> và xóa khỏi hồ sơ chăm sóc khách hàng trong vòng 30 ngày sau khi hoàn tất giao dịch hoàn tiền (chứng từ giao dịch ngân hàng được lưu trữ riêng theo thời hạn quy định của pháp luật kế toán, thuế).</p>
<p>Mời ba mẹ tham khảo thêm tại <a href="/cua-hang/">cửa hàng NEXXI Kids</a> hoặc <a href="/dieu-khoan-su-dung/">Điều khoản sử dụng &amp; mua hàng</a>.</p>',
		),
		'van-chuyen' => array(
			'title'   => 'Chính Sách Vận Chuyển',
			'content' => '<p><strong>Chính sách vận chuyển</strong> của NEXXI Kids áp dụng cho toàn bộ đơn hàng bán lẻ và bán sỉ giao nhận <strong>nội địa trong lãnh thổ Việt Nam</strong> đặt mua trực tiếp trên website <strong>https://nexxi.vn</strong> (không áp dụng giao hàng xuyên biên giới). Mọi kiện hàng đều được kiểm tra kỹ đường may, đúng mẫu, đúng mã size và đóng gói chỉn chu trước khi bàn giao cho đối tác vận chuyển.</p>

<h2>1. Phí giao hàng và 6 ưu đãi mua sắm chính thức</h2>
<p>Khách hàng đặt mua trang phục trên website <strong>https://nexxi.vn</strong> không phát sinh cước phí vận chuyển ở bất kỳ giá trị đơn hàng nội địa nào. NEXXI áp dụng đồng bộ 6 chương trình ưu đãi chính thức trên toàn hệ thống:</p>
<ul>
<li><strong>Freeship cho toàn bộ đơn hàng:</strong> Miễn phí vận chuyển toàn quốc trong phạm vi Việt Nam cho mọi đơn đặt mua trực tiếp trên website.</li>
<li><strong>Giảm giá lên đến 40%:</strong> Mức giá ưu đãi hiển thị minh bạch trên từng sản phẩm đang mở bán.</li>
<li><strong>Ưu đãi mua nhiều giảm thêm:</strong> Mua 2 sản phẩm giảm thêm 5%, Mua 3 sản phẩm giảm thêm 7%, Mua 4 sản phẩm giảm thêm 10%.</li>
<li><strong>Hỗ trợ sau bán hàng:</strong> Áp dụng <a href="/doi-tra/">Chính sách đổi trả trong vòng 15 ngày</a> linh hoạt trên toàn quốc.</li>
</ul>

<h2>2. Thời gian giao hàng dự kiến nội địa Việt Nam</h2>
<p>Thời gian nhận hàng được tính theo ngày làm việc sau khi đơn hàng được xác nhận thành công:</p>
<ul>
<li><strong>Nội thành Thành phố Hồ Chí Minh:</strong> Thời gian giao dự kiến từ 1 đến 2 ngày làm việc.</li>
<li><strong>Các tỉnh thành khác trên toàn quốc Việt Nam:</strong> Thời gian giao dự kiến từ 3 đến 5 ngày làm việc.</li>
<li><strong>Khu vực tuyến huyện, hải đảo hoặc dịp cao điểm:</strong> Thời gian vận chuyển có thể chênh lệch nhẹ tùy lịch phân tuyến của đơn vị vận chuyển địa phương và điều kiện thời tiết.</li>
</ul>

<h2>3. Quyền đồng kiểm khi nhận hàng và xử lý sự cố</h2>
<ul>
<li><strong>Đồng kiểm COD minh bạch:</strong> Quý khách có quyền mở kiện hàng kiểm tra đúng mẫu mã, màu sắc, kích cỡ và số lượng sản phẩm trước khi thanh toán cho nhân viên giao hàng.</li>
<li><strong>Hỗ trợ khi kiện hàng phát sinh sự cố:</strong> Nếu bao bì bên ngoài bị rách, ướt hoặc thiếu sản phẩm bên trong, Quý khách vui lòng giữ nguyên hiện trạng kiện hàng và liên hệ ngay Hotline/Zalo <strong>0942 958 091</strong> (8h00 – 17h00) hoặc Email <strong>' . $email_esc . '</strong>.</li>
<li><strong>Phối hợp xử lý kịp thời:</strong> Bộ phận chăm sóc khách hàng tại trang <a href="/lien-he/">Liên hệ NEXXI Kids</a> sẽ đối chiếu đơn hàng và phối hợp xử lý bổ sung hoặc đổi mới trong thời gian sớm.</li>
</ul>

<h2>4. Đơn vị vận hành &amp; bảo mật thông tin giao nhận</h2>
<p>Hoạt động bán hàng và điều phối vận chuyển trên <strong>https://nexxi.vn</strong> do <strong>HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</strong> (MST / Mã số HKD: <strong>079177011195</strong>; ĐK lần đầu: <strong>27/04/2016</strong>, thay đổi lần thứ 2: <strong>17/11/2026</strong>; Nơi cấp: <strong>Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</strong>; Địa chỉ: <strong>40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</strong>) trực tiếp vận hành. Thông tin người nhận (họ tên, số điện thoại, địa chỉ giao hàng) chỉ được chia sẻ trong phạm vi cần thiết cho đối tác vận chuyển nội địa Việt Nam để hoàn tất việc giao kiện hàng theo đúng quy định tại <a href="/chinh-sach-bao-mat/">Chính sách bảo mật thông tin &amp; quyền riêng tư</a>.</p>
<p>Mời ba mẹ tiếp tục khám phá các thiết kế mới tại <a href="/cua-hang/">cửa hàng NEXXI Kids</a>.</p>',
		),
		'chinh-sach-bao-mat' => array(
			'title'   => 'Chính Sách Bảo Mật Thông Tin & Quyền Riêng Tư (Bảo Vệ Dữ Liệu Cá Nhân)',
			'content' => '<p><strong>Phiên bản 2.3 — Hiệu lực từ ngày 29/12/2026.</strong> Chính sách này áp dụng cho toàn bộ hoạt động thương mại điện tử nội địa Việt Nam trên website <strong>https://nexxi.vn</strong> (Thương hiệu <strong>NEXXI – Nexxi Kids Fashion</strong>), do <strong>HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</strong> sở hữu và vận hành.</p>

<div style="background:#fffaf7;border:1.5px solid #f0d7ce;border-radius:16px;padding:18px 20px;margin:18px 0 24px;">
<h2 style="margin-top:0;color:#031444;">Tóm tắt dễ hiểu trong 30 giây</h2>
<p style="margin:0 0 10px;">Trước khi đọc chi tiết từng điều khoản, đây là 5 câu trả lời ngắn gọn giúp Quý phụ huynh nắm rõ cách NEXXI bảo vệ thông tin của mình:</p>
<ol style="margin:0;padding-left:20px;">
<li><strong>NEXXI thu thập gì?</strong> Họ tên, số điện thoại, email và địa chỉ giao hàng của người mua trưởng thành (từ đủ 18 tuổi trở lên); số tài khoản ngân hàng chỉ khi Quý khách yêu cầu hoàn tiền; cookie phân tích và đo lường quảng cáo mặc định tắt, chỉ bật khi Quý khách chủ động đồng ý. NEXXI không thu thập hồ sơ cá nhân của trẻ em.</li>
<li><strong>Thu để làm gì?</strong> Xác nhận đơn hàng, giao nhận nội địa Việt Nam, đổi trả trong 15 ngày, hoàn tiền, vận hành tài khoản NEXXI Club và phản hồi lời nhắn hỗ trợ/đánh giá sản phẩm. Đo lường hiệu quả website và quảng cáo chỉ chạy khi Quý khách đồng ý.</li>
<li><strong>Giữ trong bao lâu?</strong> Thông tin đơn hàng lưu 1–3 năm (chứng từ kế toán, thuế lưu 5–10 năm theo quy định pháp luật); dữ liệu kỹ thuật đo lường và địa chỉ IP/User-Agent kỹ thuật mặc định trên đơn hàng (<code>_customer_ip_address</code>, <code>_customer_user_agent</code>, <code>_fbp</code>, <code>_fbc</code>, UTM) tự động xóa sau 90 ngày; tài khoản ngân hàng hoàn tiền xóa khỏi hồ sơ CSKH trong 30 ngày sau chuyển khoản; lời nhắn tư vấn lưu tối đa 12 tháng; cookie <code>nexxi_consent</code> lưu 180 ngày.</li>
<li><strong>Ai được xem?</strong> Nhân sự nội bộ được phân quyền, đơn vị vận chuyển nội địa Việt Nam, hệ thống quản lý đơn Pancake POS và kênh báo đơn kho Zalo (đã che bớt số điện thoại và số nhà/tên đường), ngân hàng khi thanh toán/hoàn tiền, nhà cung cấp máy chủ Việt Nam (Mắt Bão), hộp thư CSKH, và Meta/Google chỉ khi Quý khách chủ động đồng ý Cookie phân tích hoặc quảng cáo. NEXXI không mua bán dữ liệu cá nhân.</li>
<li><strong>Muốn rút đồng ý hoặc xóa dữ liệu thì làm thế nào?</strong> Bấm nút <strong>&ldquo;Tùy chọn Cookie&rdquo;</strong> ở chân trang (hoặc <a href="#cookie-settings">tại đây</a>) để tắt và xóa ngay cookie không thiết yếu; đăng nhập trang <a href="/tai-khoan/#quyen-rieng-tu">Tài khoản</a> để tự bấm gửi <strong>yêu cầu tải bản sao hoặc xóa dữ liệu cá nhân</strong>; hoặc liên hệ Hotline/Zalo <strong>0942 958 091</strong> / Email <strong>' . $email_esc . '</strong>.</li>
</ol>
</div>

<h2>1. Thông tin đơn vị kiểm soát dữ liệu, căn cứ pháp lý &amp; phạm vi áp dụng</h2>
<p><strong>Đơn vị sở hữu website, Bên kiểm soát và xử lý dữ liệu cá nhân:</strong></p>
<ul>
<li><strong>Tên đầy đủ:</strong> HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</li>
<li><strong>Loại hình pháp lý:</strong> Hộ kinh doanh</li>
<li><strong>Mã số thuế (MST) / Mã số HKD:</strong> 079177011195</li>
<li><strong>Giấy chứng nhận ĐKHKD:</strong> Đăng ký lần đầu ngày <strong>27/04/2016</strong>; thay đổi lần thứ 2 ngày <strong>17/11/2026</strong></li>
<li><strong>Nơi cấp:</strong> Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</li>
<li><strong>Địa chỉ trụ sở chính:</strong> 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</li>
<li><strong>Phạm vi kinh doanh:</strong> Chỉ bán hàng và giao nhận nội địa trong lãnh thổ Việt Nam, không bán hàng xuyên biên giới.</li>
<li><strong>Thông báo website thương mại điện tử với Bộ Công Thương:</strong> <a href="https://online.gov.vn/nen-tang/7e10ce7d-19e7-47bc-a785-5cf68d3a1247" target="_blank" rel="noopener noreferrer">Hồ sơ công bố chính thức trên Cổng thông tin quản lý hoạt động thương mại điện tử (online.gov.vn)</a></li>
<li><strong>Kênh tiếp nhận liên hệ &amp; yêu cầu về dữ liệu cá nhân:</strong> Hotline/Zalo <strong>0942 958 091</strong> (8h00 – 17h00 hằng ngày) | Email: <strong>' . $email_esc . '</strong></li>
</ul>
<p><strong>Căn cứ pháp lý áp dụng:</strong> Chính sách bảo mật thông tin và quyền riêng tư này được xây dựng tuân thủ <strong>Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15</strong>, <strong>Nghị định số 356/2025/NĐ-CP</strong> quy định chi tiết một số điều của Luật Bảo vệ dữ liệu cá nhân, <strong>Luật Bảo vệ quyền lợi người tiêu dùng số 19/2023/QH15</strong>, <strong>Luật Thương mại điện tử số 122/2025/QH15</strong>, <strong>Nghị định số 52/2013/NĐ-CP</strong> (sửa đổi, bổ sung tại Nghị định số 85/2021/NĐ-CP), <strong>Luật An ninh mạng số 116/2025/QH15</strong>, <strong>Luật Dữ liệu số 60/2024/QH15</strong> và <strong>Nghị định số 91/2020/NĐ-CP</strong> về chống tin nhắn rác, thư điện tử rác, cuộc gọi rác.</p>
<p><strong>Đối tượng áp dụng:</strong> Website <strong>https://nexxi.vn</strong> chuyên kinh doanh bán lẻ và bán sỉ trang phục may mặc trong lãnh thổ Việt Nam. Mọi hoạt động đăng ký tài khoản, đặt mua hàng hóa, gửi đánh giá sản phẩm và liên hệ hỗ trợ trên website chỉ dành cho khách hàng là cá nhân từ đủ 18 tuổi trở lên có đầy đủ năng lực hành vi dân sự (phụ huynh, người giám hộ hợp pháp mua sắm cho gia đình, người mua quà tặng) hoặc tổ chức, đối tác kinh doanh hợp pháp tại Việt Nam.</p>

<h2>2. Phân loại dữ liệu cá nhân thu thập (Dữ liệu cơ bản &amp; Dữ liệu nhạy cảm)</h2>
<p>Tuân thủ phân loại tại <strong>Điều 3 và Điều 4 Nghị định số 356/2025/NĐ-CP</strong>, dữ liệu cá nhân phát sinh khi Quý khách tương tác trên <strong>https://nexxi.vn</strong> được phân tách rõ ràng thành 02 nhóm:</p>
<h3>a) Dữ liệu cá nhân cơ bản (Điều 3 Nghị định 356/2025/NĐ-CP)</h3>
<ul>
<li><strong>Thông tin định danh &amp; liên hệ của người mua trưởng thành (18+):</strong> Họ và tên người mua/người nhận hàng, số điện thoại liên hệ (bao gồm số điện thoại khi đăng ký tài khoản), địa chỉ email (bao gồm email khi đặt hàng ở mọi phương thức, kể cả thanh toán khi nhận hàng COD) và địa chỉ giao nhận hàng hóa nội địa tại Việt Nam.</li>
<li><strong>Thông tin tài khoản &amp; giao dịch:</strong> Tên đăng nhập, mật khẩu (được mã hóa một chiều trên hệ thống), lịch sử đơn hàng, lịch sử đổi trả hàng hóa, điểm tích lũy chương trình thành viên NEXXI Club, tên hiển thị/email và nội dung đánh giá sản phẩm, lời nhắn yêu cầu tư vấn gửi qua trang <a href="/lien-he/">Liên hệ</a> và nhật ký bằng chứng sự đồng ý (Consent Log).</li>
<li><strong>Thông tin kỹ thuật phiên truy cập:</strong> Địa chỉ IP (hoặc mã băm IP có muối <code>salted SHA-256</code> trong nhật ký đồng ý), loại thiết bị, trình duyệt (<code>User-Agent</code>), thời gian truy cập và nguồn giới thiệu đơn hàng (<code>UTM</code>, <code>Order Attribution</code> — chỉ ghi nhận khi được đồng ý) phục vụ bảo mật, đối soát đơn hàng và được tự động xóa/ẩn danh định kỳ sau 90 ngày theo Mục 8.</li>
</ul>
<h3>b) Dữ liệu cá nhân nhạy cảm (Điều 4 Nghị định 356/2025/NĐ-CP)</h3>
<ul>
<li><strong>Thông tin tài khoản ngân hàng phục vụ hoàn tiền (Điều 4 Khoản 10):</strong> Số tài khoản, tên chủ tài khoản và tên ngân hàng do khách hàng chủ động cung cấp khi phát sinh yêu cầu chuyển khoản hoàn tiền theo <a href="/doi-tra/">Chính sách đổi trả 15 ngày</a>. Thông tin này chỉ được sử dụng cho mục đích đối soát và chuyển khoản hoàn tiền, không sử dụng cho bất kỳ mục đích quảng cáo nào.</li>
<li><strong>Dữ liệu theo dõi hành vi sử dụng dịch vụ trên không gian mạng (Điều 4 Khoản 11):</strong> Thông tin hành vi duyệt trang, xem sản phẩm, thêm vào giỏ hàng, nguồn truy cập và sự kiện chuyển đổi mua sắm chỉ được ghi nhận khi Quý khách chủ động đồng ý qua Bảng quản lý Cookie (CMP) hoặc ô tùy chọn tự nguyện tại trang Thanh toán theo cơ chế công khai minh bạch tại Mục 6.</li>
</ul>
<p><strong>Hậu quả khi không cung cấp thông tin:</strong> Họ tên, số điện thoại, địa chỉ email đặt hàng (kể cả đơn COD) và địa chỉ giao hàng là các thông tin cần thiết để xác nhận đơn hàng, cập nhật thông tin giao nhận nội địa và hỗ trợ đổi trả sau bán hàng (nếu phát sinh); số điện thoại khi đăng ký tài khoản giúp liên hệ xác nhận đơn hàng, giao hàng và hỗ trợ đổi trả thuận tiện; nếu không cung cấp, Hộ kinh doanh không thể hoàn tất việc xử lý giao dịch và chăm sóc sau bán hàng. Các thông tin tùy chọn (như gửi đánh giá sản phẩm hoặc bật Cookie phân tích/quảng cáo) hoàn toàn không bắt buộc và việc từ chối không làm ảnh hưởng đến quyền đặt mua hàng hóa cơ bản của Quý khách.</p>

<h2>3. Mục đích, căn cứ pháp lý và phạm vi sử dụng dữ liệu cá nhân</h2>
<p>Dữ liệu cá nhân của Quý khách được thu thập và sử dụng đúng phạm vi cho từng mục đích cụ thể sau:</p>
<ul>
<li><strong>Thực hiện hợp đồng mua bán &amp; nghĩa vụ pháp lý (Điều 19 Khoản 1 điểm d Luật 91/2025/QH15):</strong> Xác nhận đơn hàng (gồm gửi email xác nhận đơn hàng cho cả đơn thanh toán khi nhận hàng COD và thanh toán chuyển khoản), đóng gói, vận chuyển nội địa toàn quốc, hỗ trợ đồng kiểm COD, thực hiện đổi trả trong vòng 15 ngày, chăm sóc sau bán hàng, chuyển khoản hoàn tiền, giải quyết khiếu nại và lưu trữ chứng từ giao dịch, kế toán, thuế theo quy định pháp luật.</li>
<li><strong>Quản trị tài khoản &amp; chương trình thành viên NEXXI Club (Điều 9 Luật 91/2025/QH15):</strong> Cung cấp tính năng tra cứu lịch sử mua hàng, quản lý sổ địa chỉ giao nhận, danh sách sản phẩm yêu thích, tự gửi yêu cầu dữ liệu cá nhân và ghi nhận điểm thưởng thành viên khi khách hàng chủ động đăng ký và sử dụng tài khoản (số điện thoại đăng ký tài khoản được dùng để phục vụ xác nhận đơn hàng, giao hàng và hỗ trợ đổi trả sau bán hàng khi phát sinh).</li>
<li><strong>Hỗ trợ tư vấn, chăm sóc khách hàng &amp; kiểm duyệt đánh giá sản phẩm (Điều 9 Luật 91/2025/QH15):</strong> Tiếp nhận và giải đáp yêu cầu tư vấn chọn mã size trang phục, kiểm tra trạng thái đơn hàng, đổi size hoặc hợp tác phân phối qua biểu mẫu Liên hệ, Hotline/Zalo và Email; kiểm duyệt và hiển thị nhận xét sản phẩm khi khách hàng chủ động gửi đánh giá.</li>
<li><strong>Đo lường hiệu quả thương mại điện tử, tối ưu trải nghiệm &amp; quảng cáo trực tuyến (Điều 9 &amp; Điều 28 Khoản 8 Luật 91/2025/QH15):</strong> Chỉ kích hoạt khi có sự đồng ý tự nguyện của khách hàng để phân tích lưu lượng truy cập, đo lường hiệu quả chiến dịch bán hàng và tối ưu hiển thị quảng cáo phù hợp cho người mua trưởng thành.</li>
<li><strong>Thông báo giao dịch &amp; thông điệp tiếp thị điện tử (Điều 28 Khoản 3–5 Luật 91/2025/QH15 &amp; Nghị định 91/2020/NĐ-CP):</strong> Website <strong>https://nexxi.vn</strong> hiện <strong>không triển khai biểu mẫu đăng ký nhận bản tin email khuyến mãi ở chân trang</strong>. Hệ thống chỉ gửi email giao dịch cần thiết (xác nhận đơn hàng, xác thực/khôi phục mật khẩu, xác nhận yêu cầu dữ liệu cá nhân, phản hồi hỗ trợ). Trường hợp sau này NEXXI triển khai biểu mẫu nhận tin ưu đãi riêng, việc gửi tin khuyến mãi chỉ thực hiện khi có sự đồng ý chủ động độc lập (không tích sẵn) của Quý khách kèm tùy chọn từ chối miễn phí.</li>
</ul>

<h2>4. Nguyên tắc lấy sự đồng ý, Nhật ký đồng ý phía máy chủ và cơ chế rút lại sự đồng ý</h2>
<ul>
<li><strong>Thông báo trước khi đồng ý &amp; không tích sẵn ô lựa chọn (Điều 9 Khoản 2–4 Luật 91/2025/QH15 &amp; Điều 17 Luật 19/2023/QH15):</strong> Trước hoặc tại thời điểm thu thập dữ liệu, NEXXI công khai đầy đủ chính sách này để Quý khách biết rõ loại dữ liệu, mục đích xử lý, danh tính bên kiểm soát cùng quyền và nghĩa vụ của mình. Trên tất cả các biểu mẫu gồm <strong>Đăng ký tài khoản tại <a href="/tai-khoan/">Tài khoản</a></strong>, <strong>Đặt hàng tại <a href="/thanh-toan/">Thanh toán</a></strong>, <strong>Biểu mẫu <a href="/lien-he/">Liên hệ</a></strong> và <strong>Biểu mẫu Đánh giá sản phẩm</strong>, toàn bộ ô đánh dấu đồng ý đều <strong>không tích sẵn</strong>; khách hàng chủ động tích chọn xác nhận từ đủ 18 tuổi trở lên và đồng ý trước khi gửi dữ liệu.</li>
<li><strong>Tách bạch mục đích tiếp thị, không ép buộc khi mua hàng (Điều 9 Khoản 4 điểm a–b Luật 91/2025/QH15):</strong> Tại trang <a href="/thanh-toan/">Thanh toán</a>, nếu Quý khách chưa bật đồng ý đo lường qua Bảng quản lý Cookie, hệ thống chỉ hiển thị thêm một ô đánh dấu <strong>tùy chọn (không tích sẵn và hoàn toàn không bắt buộc)</strong> để khách hàng tự do quyết định có cho phép đo lường chuyển đổi &amp; tiếp thị hay không. Việc không tích ô tùy chọn này không làm ảnh hưởng đến quyền đặt mua hàng hóa; sự im lặng hay không phản hồi không bao giờ được suy diễn là sự đồng ý.</li>
<li><strong>Lưu trữ Nhật ký đồng ý phía máy chủ có thể kiểm chứng cho cả khách vãng lai &amp; thành viên (Điều 9 Khoản 3 Luật 91/2025/QH15):</strong> Mọi hành động đồng ý, từ chối, cập nhật hoặc rút lại sự đồng ý đều được ghi nhận đồng bộ trên máy chủ tại bảng nhật ký chuyên biệt (<code>nexxi_consent_logs</code> — lưu mã phiên đồng ý <code>consent_id</code>, hành động, nguồn biểu mẫu/CMP, trạng thái phân tích/tiếp thị, phiên bản chính sách <code>2.3</code>, dấu thời gian UTC và mã băm IP/User-Agent có muối <code>salted SHA-256</code>, không lưu dữ liệu nhận dạng thừa) cùng các bản ghi gắn theo đối tượng gồm <code>nexxi_reg_consent_log</code> (đăng ký tài khoản), <code>_nexxi_checkout_consent_log</code> &amp; <code>_nexxi_consent_marketing_at</code> (đặt hàng thanh toán), <code>_nexxi_review_consent_log</code> (đánh giá sản phẩm) và <code>nexxi_cookie_consent_log</code> (lịch sử Cookie thành viên).</li>
<li><strong>Cơ chế rút lại sự đồng ý tức thì (Điều 10 Luật 91/2025/QH15):</strong> Quý khách có quyền rút lại sự đồng ý bất kỳ lúc nào ngay trên website bằng cách bấm nút cố định <strong>&ldquo;Tùy chọn Cookie&rdquo;</strong> ở chân trang (Footer), bấm <a href="#cookie-settings">Mở bảng Tùy chọn Cookie</a>, thao tác tại khu vực <a href="/tai-khoan/#quyen-rieng-tu">Quyền riêng tư trong trang Tài khoản</a>, hoặc gửi yêu cầu tới Hotline/Zalo <strong>0942 958 091</strong> / Email <strong>' . $email_esc . '</strong>. Việc rút lại sự đồng ý không làm ảnh hưởng đến tính hợp pháp của các hoạt động xử lý đã thực hiện trước thời điểm rút đồng ý.</li>
</ul>

<h2>5. Chính sách bảo vệ dữ liệu cá nhân của trẻ em (Người dưới 16 tuổi)</h2>
<p>Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan tuân thủ nghiêm ngặt quy định bảo vệ trẻ em theo <strong>Luật Trẻ em năm 2016</strong>, <strong>Điều 24 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15</strong> (xác định trẻ em là <strong>người dưới 16 tuổi</strong>), đồng thời đáp ứng chuẩn mực quốc tế về không hướng tới trẻ em dưới 13 tuổi theo Điều khoản Công cụ Kinh doanh của Meta và nguyên tắc COPPA:</p>
<ul>
<li>Website <strong>https://nexxi.vn</strong> không hướng tới đối tượng trẻ em tự truy cập, không cung cấp trò chơi hay nội dung giải trí dành cho trẻ em và không cho phép trẻ em tự đăng ký tài khoản hay tự đặt mua hàng hóa.</li>
<li><strong>Không thu thập và không lưu trữ hồ sơ dữ liệu cá nhân của trẻ em trên website:</strong> Hệ thống website đã loại bỏ hoàn toàn các biểu mẫu lưu trữ hồ sơ sinh nhật, tên, ngày sinh hay giới tính của trẻ em trong khu vực tài khoản khách hàng; trang <a href="/lien-he/">Liên hệ</a> và biểu mẫu Đánh giá sản phẩm đều có nhắc nhở không nhập thông tin định danh cá nhân (họ tên, ngày sinh) của trẻ em.</li>
<li>Công cụ bảng quy đổi mã size trang phục trên website hoạt động hoàn toàn cục bộ trên trình duyệt của phụ huynh để tham khảo kích cỡ quần áo, không truyền và không lưu trữ dữ liệu nhập liệu về máy chủ.</li>
<li><strong>Nguyên tắc đồng ý kép đối với trẻ em từ đủ 07 tuổi trở lên (Điều 24 Khoản 2 Luật 91/2025/QH15):</strong> Người đại diện theo pháp luật thay mặt trẻ em thực hiện các quyền của chủ thể dữ liệu cá nhân (trừ trường hợp quy định tại Khoản 1 Điều 19 Luật 91/2025/QH15). Trường hợp phát sinh bất kỳ hoạt động xử lý nào nhằm công bố, tiết lộ thông tin về đời sống riêng tư, bí mật cá nhân của trẻ em (ví dụ đăng tải hình ảnh phản hồi có thể nhận diện trẻ em) đối với <strong>trẻ em từ đủ 07 tuổi trở lên</strong>, bắt buộc phải có <strong>sự đồng ý đồng thời của cả trẻ em và người đại diện theo pháp luật</strong>.</li>
<li><strong>Ngừng xử lý và xóa bỏ dữ liệu (Điều 24 Khoản 3 Luật 91/2025/QH15):</strong> NEXXI ngừng xử lý và xóa bỏ ngay dữ liệu cá nhân của trẻ em khi người đã đồng ý rút lại sự đồng ý, khi phát hiện dữ liệu do trẻ em dưới 16 tuổi (hoặc người dưới 18 tuổi) tự gửi mà chưa có sự đồng ý hợp pháp của cha mẹ/người giám hộ, hoặc khi có yêu cầu của cơ quan nhà nước có thẩm quyền.</li>
</ul>

<h2 id="cookie">6. Chính sách Cookie, Bảng quản lý đồng ý (CMP), quảng cáo hành vi và quyền từ chối</h2>
<p>Nhằm giảm thiểu việc chia sẻ dữ liệu ra ngoài hệ thống, website <strong>https://nexxi.vn</strong> đã <strong>tắt hoàn toàn Jetpack Stats, WooCommerce Analytics (stats.wp.com) và dịch vụ ảnh đại diện Gravatar (gravatar.com)</strong> trên giao diện người dùng; đồng thời <strong>tự lưu trữ nội bộ toàn bộ phông chữ hiển thị (self-hosted fonts) và ảnh đại diện thành viên</strong> ngay trên máy chủ Việt Nam của <strong>nexxi.vn</strong> (không còn truyền địa chỉ IP khách truy cập sang Google Fonts hay Gravatar).</p>
<p><strong>Cơ chế chặn mặc định trước khi đồng ý &amp; Bảng quản lý Cookie (CMP) tuân thủ Điều 28 Khoản 8 &amp; Điều 29 Khoản 3–4 Luật 91/2025/QH15:</strong></p>
<ul>
<li><strong>Bảng thông báo lựa chọn ngang hàng 1:1:</strong> Khi truy cập website lần đầu, Quý khách được hiển thị Bảng thông báo Cookie với hai nút chính ngang hàng kích thước 1:1 là <strong>Đồng ý tất cả</strong> và <strong>Từ chối không thiết yếu</strong>, kèm nút <strong>Tùy chỉnh</strong> chi tiết theo từng nhóm.</li>
<li><strong>Cookie thiết yếu (luôn hoạt động để vận hành website):</strong> Gồm Cookie phiên đăng nhập WordPress, giỏ hàng WooCommerce, bảo mật chống giả mạo yêu cầu (CSRF) và Cookie lưu lựa chọn quyền riêng tư <strong><code>nexxi_consent</code> (thời hạn lưu trữ 180 ngày, kèm mã phiên <code>cid</code> ẩn danh)</strong> nhằm ghi nhớ quyết định đồng ý hoặc từ chối của Quý khách.</li>
<li><strong>Cookie &amp; công cụ phân tích, quảng cáo không thiết yếu (MẶC ĐỊNH TẮT trước khi có sự đồng ý):</strong> Toàn bộ công cụ gồm <strong>Meta Pixel (ID 3331438223710770)</strong>, <strong>Meta Conversions API (CAPI)</strong> phía máy chủ, <strong>Google Tag (GT-NNXM2DLF)</strong> và phân bổ nguồn đơn hàng (<strong>WooCommerce Order Attribution / sourcebuster</strong>) đều bị chặn mặc định khi chưa có sự đồng ý và chỉ được kích hoạt sau khi Quý khách chủ động đồng ý cho nhóm mục đích tương ứng qua Bảng Cookie (CMP) hoặc ô tùy chọn tự nguyện tại trang Thanh toán. Riêng khu vực tài khoản cá nhân (<a href="/tai-khoan/">/tai-khoan/</a>) không kích hoạt Meta Pixel và Google Tag.</li>
<li><strong>Tôn trọng tín hiệu quyền riêng tư của trình duyệt:</strong> Hệ thống tự động nhận diện và tôn trọng tín hiệu <strong>Global Privacy Control (GPC)</strong> và <strong>Do Not Track (DNT)</strong> được bật trên trình duyệt của Quý khách để giữ trạng thái từ chối theo dõi mặc định.</li>
<li><strong>Thay đổi lựa chọn, rút đồng ý &amp; tự động xóa Cookie ngay lập tức:</strong> Quý khách có thể điều chỉnh hoặc rút lại sự đồng ý bất kỳ lúc nào bằng cách bấm nút cố định <strong>&ldquo;Tùy chọn Cookie&rdquo;</strong> tại chân trang (Footer) trên mọi trang hoặc bấm trực tiếp tại liên kết <a href="#cookie-settings">Mở bảng Tùy chọn Cookie</a>. Ngay khi Quý khách chọn từ chối hoặc rút lại sự đồng ý, hệ thống ghi nhận sự kiện rút đồng ý vào nhật ký máy chủ, <strong>tự động dừng toàn bộ luồng gửi dữ liệu phân tích/quảng cáo (bao gồm dừng gửi sự kiện máy chủ qua Meta CAPI)</strong> và <strong>tự động xóa các Cookie không thiết yếu</strong> (<code>_fbp</code>, <code>_fbc</code>, <code>_nexxi_fbc_paid</code>, <code>_nexxi_utm</code>, <code>_ga*</code>, <code>_gid</code>, <code>_gcl_*</code>, <code>sbjs_*</code>), chỉ giữ lại Cookie thiết yếu <code>nexxi_consent</code> để lưu trạng thái từ chối.</li>
<li><strong>Kênh hỗ trợ bổ sung:</strong> Quý khách cũng có thể điều chỉnh tùy chọn quảng cáo tại Google Ad Settings, Meta Ad Preferences, cài đặt trình duyệt hoặc liên hệ Hotline/Zalo <strong>0942 958 091</strong> / Email <strong>' . $email_esc . '</strong>.</li>
</ul>

<h2>7. Tổ chức, cá nhân tiếp cận dữ liệu và việc chuyển dữ liệu ra nước ngoài</h2>
<p><strong>Cam kết không mua bán dữ liệu cá nhân:</strong> Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan nghiêm cấm và không thực hiện hành vi mua, bán dữ liệu cá nhân của khách hàng dưới mọi hình thức theo <strong>Điều 7 Khoản 6 Luật 91/2025/QH15</strong>.</p>
<p><strong>Lưu trữ dữ liệu gốc &amp; tài nguyên nội bộ tại Việt Nam:</strong> Hộ kinh doanh chỉ phục vụ giao dịch bán hàng và giao nhận nội địa Việt Nam; toàn bộ cơ sở dữ liệu website, hồ sơ đơn hàng gốc, phông chữ hiển thị và ảnh đại diện thành viên của <strong>https://nexxi.vn</strong> đều được lưu trữ nội bộ trên hạ tầng máy chủ đặt tại Việt Nam do nhà cung cấp <strong>Mắt Bão</strong> vận hành. Website không còn truyền dữ liệu truy cập của khách hàng tới Jetpack Stats, WooCommerce Analytics, Gravatar hay máy chủ Google Fonts bên ngoài.</p>
<p><strong>Danh sách đầy đủ các tổ chức, cá nhân có thể tiếp cận thông tin (Điều 69 Nghị định 52/2013/NĐ-CP &amp; Điều 17 Luật 91/2025/QH15):</strong></p>
<ul>
<li><strong>Nhân sự nội bộ được phân quyền của Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan:</strong> Bộ phận xử lý đơn hàng, đóng gói giao vận, kế toán và chăm sóc khách hàng trong phạm vi nhiệm vụ được giao (quyền xuất dữ liệu CSV đơn hàng được giới hạn cho quản trị viên và có ghi nhật ký kiểm soát).</li>
<li><strong>Đơn vị vận chuyển nội địa Việt Nam:</strong> Các đối tác giao nhận chuyển phát nội địa để vận chuyển kiện hàng đến đúng địa chỉ người nhận và thu hộ COD (chỉ tiếp cận họ tên, số điện thoại, địa chỉ giao hàng và giá trị thu hộ).</li>
<li><strong>Nền tảng quản lý bán hàng &amp; thông báo vận hành kho:</strong> Nền tảng quản lý đơn hàng <strong>Pancake POS</strong> (pos.pages.fm) và kênh thông báo trạng thái đơn hàng qua <strong>Zalo</strong> phục vụ điều phối kho vận (tin nhắn thông báo kho qua Zalo áp dụng che bớt số điện thoại và số nhà/tên đường để hạn chế tối đa lộ lọt thông tin cá nhân).</li>
<li><strong>Ngân hàng thương mại tại Việt Nam:</strong> Tiếp cận thông tin giao dịch chuyển khoản khi khách hàng thanh toán chuyển khoản hoặc nhận hoàn tiền đổi trả.</li>
<li><strong>Đơn vị hạ tầng lưu trữ &amp; thư điện tử chăm sóc khách hàng:</strong> Nhà cung cấp máy chủ đặt tại Việt Nam (<strong>Mắt Bão</strong>) và hộp thư chăm sóc khách hàng (<strong>' . $email_esc . '</strong>).</li>
<li><strong>Đối tác công cụ phân tích, đo lường &amp; quảng cáo (chỉ kích hoạt khi có sự đồng ý của khách hàng):</strong> <strong>Meta Platforms, Inc.</strong> (Meta Pixel &amp; Meta Conversions API) và <strong>Google LLC</strong> (Google Tag). Máy chủ <strong>https://nexxi.vn</strong> chỉ kích hoạt gửi sự kiện chuyển đổi qua Meta CAPI đối với các phiên truy cập và đơn hàng đã được khách hàng chủ động đồng ý cho mục đích Quảng cáo &amp; Tiếp thị.</li>
<li><strong>Cơ quan nhà nước có thẩm quyền:</strong> Cung cấp theo yêu cầu hợp pháp bằng văn bản của cơ quan có thẩm quyền tại Việt Nam.</li>
</ul>
<p><strong>Minh bạch về chuyển dữ liệu cá nhân ra nước ngoài (Điều 12, 20, 21, 22 &amp; 38 Luật 91/2025/QH15):</strong> Mặc dù hoạt động kinh doanh chỉ phục vụ giao dịch nội địa Việt Nam và dữ liệu đơn hàng gốc lưu trữ tại máy chủ Việt Nam (Mắt Bão), Quý khách được thông báo minh bạch rằng dịch vụ hộp thư chăm sóc khách hàng và các nền tảng đo lường, quảng cáo bên thứ ba (<strong>Meta Platforms, Inc.</strong> và <strong>Google LLC</strong> — chỉ kích hoạt khi được khách hàng chủ động đồng ý) vận hành hệ thống máy chủ toàn cầu đặt ngoài lãnh thổ Việt Nam. Theo <strong>Điều 12 Khoản 1 Luật 91/2025/QH15</strong>, dữ liệu cá nhân sau khi được mã hóa hoặc băm (như email, số điện thoại, họ tên băm bằng chuẩn SHA-256 khi gửi qua Meta Conversions API) vẫn là dữ liệu cá nhân. Hộ kinh doanh áp dụng cổng kiểm soát chặt theo sự đồng ý (không truyền dữ liệu đo lường/quảng cáo ra nước ngoài nếu khách chưa đồng ý), mã hóa truyền tải SSL/TLS, và tuân thủ quy trình đánh giá tác động xử lý, chuyển dữ liệu cá nhân ra nước ngoài theo <strong>Điều 20, Điều 21, Điều 22, Điều 38 Luật 91/2025/QH15</strong> và hướng dẫn hiện hành của cơ quan nhà nước có thẩm quyền.</p>

<h2>8. Thời gian lưu trữ, xóa tự động, hủy và khử nhận dạng dữ liệu cá nhân</h2>
<p>Dữ liệu cá nhân chỉ được lưu trữ trong thời gian phù hợp với mục đích xử lý và yêu cầu của pháp luật Việt Nam (<strong>Điều 3 Khoản 3, Điều 14, Điều 28 Khoản 8 điểm b Luật 91/2025/QH15; Luật Thương mại điện tử 122/2025/QH15</strong>):</p>
<ul>
<li><strong>Thông tin đơn hàng &amp; giao dịch thương mại điện tử:</strong> Lưu trữ từ <strong>01 năm</strong> đến <strong>03 năm</strong> kể từ thời điểm hoàn tất giao dịch để phục vụ đổi trả, giải quyết tranh chấp và nghĩa vụ lưu trữ giao dịch thương mại điện tử; chứng từ kế toán, hóa đơn, hồ sơ thuế lưu trữ từ <strong>05 năm đến 10 năm</strong> theo Luật Kế toán và pháp luật về thuế.</li>
<li><strong>Dữ liệu kỹ thuật &amp; đo lường gắn trên đơn hàng (Tự động xóa/làm rỗng sau 90 ngày):</strong> Website tích hợp tác vụ tự động định kỳ (<strong>WP-Cron</strong>) để <strong>tự động xóa bỏ và làm rỗng đồng thời cả dữ liệu đo lường lẫn địa chỉ IP, thông tin trình duyệt kỹ thuật mặc định trên đơn hàng</strong> (gồm <code>_customer_ip_address</code>, <code>_customer_user_agent</code>, <code>_nexxi_client_ip</code>, <code>_nexxi_client_ua</code>, mã cookie đo lường <code>_fbp</code>, <code>_fbc</code>, tham số chiến dịch <code>UTM</code>, thông tin nguồn truy cập <code>Order Attribution</code>, <code>_nexxi_event_source_url</code> và <code>_nexxi_capi_purchase_fbtrace</code>) sau <strong>90 ngày</strong> kể từ ngày đặt hàng.</li>
<li><strong>Nhật ký bằng chứng sự đồng ý (Consent Logs):</strong> Các bản ghi tại bảng <code>nexxi_consent_logs</code> cùng <code>nexxi_reg_consent_log</code>, <code>_nexxi_checkout_consent_log</code>, <code>_nexxi_review_consent_log</code> và <code>nexxi_cookie_consent_log</code> được bảo lưu an toàn làm bằng chứng hợp pháp chứng minh sự đồng ý của chủ thể dữ liệu theo <strong>Điều 9 Khoản 3 và Điều 14 Khoản 2 Luật 91/2025/QH15</strong> (khi khách yêu cầu xóa dữ liệu, hệ thống gỡ liên kết mã tài khoản <code>user_id = 0</code> để giữ bản ghi chứng cứ ẩn danh).</li>
<li><strong>Tài khoản thành viên &amp; điểm tích lũy NEXXI Club:</strong> Lưu trữ trong thời gian tài khoản hoạt động hoặc đến khi chủ thể dữ liệu yêu cầu xóa; tài khoản không có tương tác liên tục trong <strong>24 tháng</strong> sẽ được rà soát thông báo trước khi xóa hoặc khử nhận dạng.</li>
<li><strong>Thông tin liên hệ tư vấn &amp; giải quyết khiếu nại:</strong> Lưu trữ tối đa <strong>12 tháng</strong> kể từ khi hoàn tất hỗ trợ hoặc xử lý xong khiếu nại.</li>
<li><strong>Thông tin tài khoản ngân hàng hoàn tiền:</strong> Xóa khỏi hồ sơ chăm sóc khách hàng trong vòng <strong>30 ngày</strong> sau khi hoàn tất giao dịch chuyển khoản hoàn tiền (chứng từ giao dịch ngân hàng được lưu riêng theo thời hạn kế toán/thuế).</li>
<li><strong>Cookie trên trình duyệt:</strong> Cookie thiết yếu <code>nexxi_consent</code> có thời hạn lưu trữ <strong>180 ngày</strong>; các Cookie không thiết yếu (khi được khách hàng đồng ý) lưu theo vòng đời kỹ thuật tối đa <strong>90–180 ngày</strong> và bị hệ thống tự động xóa ngay khi khách hàng chọn từ chối hoặc rút lại sự đồng ý qua nút <strong>Tùy chọn Cookie</strong>.</li>
</ul>
<p><strong>Nguyên tắc xóa, hủy &amp; khử nhận dạng (Điều 14 Luật 91/2025/QH15):</strong> Dữ liệu cá nhân được xóa hoặc hủy an toàn khi chủ thể dữ liệu yêu cầu hợp lệ, khi hoàn thành mục đích xử lý, khi hết thời hạn lưu trữ, theo thỏa thuận hoặc theo quyết định của cơ quan nhà nước có thẩm quyền. NEXXI áp dụng biện pháp kỹ thuật ngăn ngừa cố ý khôi phục trái phép sau khi xóa và không tái nhận dạng trái phép đối với dữ liệu đã khử nhận dạng. Trong một số trường hợp theo <strong>Điều 14 Khoản 2 và Điều 19 Luật 91/2025/QH15</strong> (như nghĩa vụ lưu chứng từ thuế/kế toán, lưu trữ dữ liệu thương mại điện tử, bảo lưu bằng chứng nhật ký đồng ý ẩn danh theo Điều 9 Khoản 3 hoặc phục vụ giải quyết tranh chấp đang diễn ra), việc xóa một phần dữ liệu có thể chưa thực hiện ngay và NEXXI sẽ giải thích rõ căn cứ pháp lý cho Quý khách.</p>

<h2>9. Quyền, nghĩa vụ của chủ thể dữ liệu và thời hạn giải quyết yêu cầu</h2>
<h3>a) 06 nhóm quyền của chủ thể dữ liệu cá nhân (Điều 4 Khoản 1 Luật 91/2025/QH15)</h3>
<ol>
<li><strong>Quyền được biết:</strong> Được thông báo minh bạch về toàn bộ hoạt động xử lý dữ liệu cá nhân của mình.</li>
<li><strong>Quyền đồng ý, không đồng ý hoặc rút lại sự đồng ý:</strong> Tự do lựa chọn đồng ý, từ chối hoặc rút lại sự đồng ý đối với từng mục đích xử lý dữ liệu (bao gồm thay đổi ngay qua nút <strong>Tùy chọn Cookie</strong> ở chân trang).</li>
<li><strong>Quyền xem, chỉnh sửa hoặc yêu cầu chỉnh sửa:</strong> Tự truy cập, xem và cập nhật thông tin tài khoản, sổ địa chỉ trực tiếp tại trang <a href="/tai-khoan/">Tài khoản</a> hoặc yêu cầu NEXXI chỉnh sửa thông tin chưa chính xác.</li>
<li><strong>Quyền yêu cầu cung cấp, xóa, hạn chế xử lý và phản đối xử lý:</strong> Tự gửi yêu cầu tải bản sao dữ liệu cá nhân hoặc yêu cầu xóa dữ liệu ngay trên trang <a href="/tai-khoan/#quyen-rieng-tu">Tài khoản</a>, hoặc yêu cầu hạn chế phạm vi xử lý, phản đối xử lý dữ liệu cho mục đích quảng cáo, tiếp thị.</li>
<li><strong>Quyền khiếu nại, tố cáo, khởi kiện và yêu cầu bồi thường thiệt hại:</strong> Thực hiện quyền khiếu nại, tố cáo, khởi kiện và đòi bồi thường thiệt hại theo quy định pháp luật khi quyền về dữ liệu cá nhân bị xâm phạm.</li>
<li><strong>Quyền yêu cầu cơ quan, tổ chức thực hiện biện pháp bảo vệ:</strong> Yêu cầu cơ quan có thẩm quyền hoặc Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan áp dụng các biện pháp bảo vệ dữ liệu cá nhân theo quy định pháp luật.</li>
</ol>
<h3>b) Nghĩa vụ của chủ thể dữ liệu cá nhân (Điều 4 Khoản 2 Luật 91/2025/QH15)</h3>
<p>Chủ thể dữ liệu có nghĩa vụ tự bảo vệ dữ liệu cá nhân và mật khẩu tài khoản của mình; tôn trọng, bảo vệ dữ liệu cá nhân của người khác; cung cấp thông tin chính xác, đầy đủ khi giao dịch và đồng ý xử lý; tuân thủ pháp luật về bảo vệ dữ liệu cá nhân và không lợi dụng việc thực hiện quyền để xâm phạm quyền, lợi ích hợp pháp của tổ chức, cá nhân khác.</p>
<h3>c) Công cụ tự phục vụ yêu cầu dữ liệu (Self-Service DSAR) &amp; thời hạn giải quyết theo Điều 5 Nghị định 356/2025/NĐ-CP</h3>
<p>Thành viên đã đăng nhập có thể tự thao tác trực tiếp tại mục <strong>Quyền riêng tư &amp; Dữ liệu cá nhân</strong> trên trang <a href="/tai-khoan/#quyen-rieng-tu">/tai-khoan/</a> để kích hoạt ngay <strong>Yêu cầu tải bản sao dữ liệu cá nhân (WordPress Personal Data Exporter)</strong> hoặc <strong>Yêu cầu xóa dữ liệu cá nhân (Personal Data Eraser)</strong> đối với toàn bộ thông tin tài khoản, đơn hàng, các trường dữ liệu tùy biến, nhật ký đánh giá sản phẩm (<code>_nexxi_review_consent_log</code>) và nhật ký bằng chứng đồng ý trên máy chủ (<code>nexxi_consent_logs</code>). Khách đặt hàng không tạo tài khoản có thể gửi yêu cầu qua Hotline/Zalo <strong>0942 958 091</strong> hoặc Email <strong>' . $email_esc . '</strong>. Sau khi xác minh danh tính qua email chính chủ hoặc thông tin đơn hàng đã đăng ký, NEXXI thực hiện đúng 04 mốc thời hạn tại <strong>Điều 5 Nghị định 356/2025/NĐ-CP</strong>:</p>
<ul>
<li><strong>Phản hồi sơ bộ về trình tự, thủ tục và tiếp nhận yêu cầu:</strong> Trong thời hạn tối đa <strong>02 ngày làm việc</strong> kể từ ngày nhận được yêu cầu.</li>
<li><strong>Thực hiện yêu cầu xem, chỉnh sửa hoặc cung cấp (trích xuất) dữ liệu cá nhân:</strong> Trong thời hạn tối đa <strong>10 ngày</strong> (hoặc <strong>15 ngày</strong> nếu có liên quan đến bên xử lý/bên thứ ba; trường hợp phức tạp được gia hạn tối đa 01 lần không quá <strong>10 ngày</strong> và thông báo rõ lý do).</li>
<li><strong>Thực hiện yêu cầu rút lại sự đồng ý, hạn chế xử lý hoặc phản đối xử lý dữ liệu cá nhân:</strong> Trong thời hạn tối đa <strong>15 ngày</strong> (hoặc <strong>20 ngày</strong> nếu có liên quan đến bên xử lý/bên thứ ba; trường hợp phức tạp được gia hạn tối đa 01 lần không quá <strong>15 ngày</strong> và thông báo rõ lý do).</li>
<li><strong>Thực hiện yêu cầu xóa/ẩn danh dữ liệu cá nhân:</strong> Trong thời hạn tối đa <strong>20 ngày</strong> (hoặc <strong>30 ngày</strong> nếu có liên quan đến bên xử lý/bên thứ ba).</li>
</ul>

<h2>10. Biện pháp bảo vệ an toàn dữ liệu và cam kết thông báo sự cố (24 giờ / 72 giờ)</h2>
<p>Tuân thủ <strong>Điều 18 và Điều 37 Luật 91/2025/QH15</strong> cùng <strong>Luật An ninh mạng số 116/2025/QH15</strong>, NEXXI áp dụng đồng bộ các biện pháp bảo vệ gồm: mã hóa đường truyền HTTPS/TLS trên toàn website, tường lửa bảo vệ hệ thống (WAF) ngăn chặn truy cập và thu thập dữ liệu trái phép, phân quyền truy cập nội bộ theo nhu cầu công việc tối thiểu, giới hạn và ghi nhật ký xuất dữ liệu quản trị, che bớt thông tin cá nhân trên kênh thông báo kho, sao lưu dự phòng và rà soát bảo mật định kỳ.</p>
<p><strong>Cam kết thông báo sự cố an toàn thông tin và vi phạm bảo vệ dữ liệu cá nhân:</strong></p>
<ul>
<li><strong>Thông báo trong thời hạn 24 giờ (Điều 19 Khoản 2 Luật Bảo vệ quyền lợi người tiêu dùng số 19/2023/QH15):</strong> Trường hợp hệ thống thông tin bị tấn công làm phát sinh nguy cơ mất an toàn thông tin của người tiêu dùng, Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan thực hiện thông báo cho cơ quan quản lý nhà nước có thẩm quyền trong thời hạn <strong>24 giờ</strong> kể từ thời điểm phát hiện sự cố và triển khai ngay các biện pháp ngăn chặn, bảo vệ hệ thống.</li>
<li><strong>Thông báo trong thời hạn tối đa 72 giờ tới Cục A05 — Bộ Công an (Điều 23 Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15):</strong> Khi phát hiện hành vi vi phạm quy định về bảo vệ dữ liệu cá nhân có khả năng gây tổn hại đến quốc phòng, an ninh quốc gia, trật tự, an toàn xã hội hoặc xâm phạm tính mạng, sức khỏe, danh dự, nhân phẩm, tài sản của chủ thể dữ liệu, Hộ kinh doanh lập biên bản xác nhận, áp dụng biện pháp khắc phục và thông báo cho Cơ quan chuyên trách bảo vệ dữ liệu cá nhân (<strong>Cục An ninh mạng và phòng, chống tội phạm sử dụng công nghệ cao — Cục A05, Bộ Công an</strong>) trong thời hạn tối đa <strong>72 giờ</strong> kể từ khi phát hiện, đồng thời thông báo kịp thời đến khách hàng bị ảnh hưởng kèm hướng dẫn tự bảo vệ tài khoản.</li>
</ul>

<h2>11. Cơ chế tiếp nhận và giải quyết khiếu nại liên quan đến thông tin cá nhân</h2>
<p>Tuân thủ <strong>Điều 69 Khoản 1 điểm g Nghị định 52/2013/NĐ-CP</strong> và <strong>Điều 4 Khoản 1 điểm đ Luật 91/2025/QH15</strong>, khi phát hiện hoặc nghi ngờ thông tin cá nhân bị sử dụng sai mục đích, vượt phạm vi đã thông báo hoặc bị tiết lộ trái phép, Quý khách vui lòng gửi khiếu nại qua Hotline/Zalo <strong>0942 958 091</strong>, Email <strong>' . $email_esc . '</strong> hoặc gửi văn bản về địa chỉ <strong>40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</strong>.</p>
<ol>
<li><strong>Tiếp nhận &amp; xác nhận:</strong> Ghi nhận hồ sơ khiếu nại và phản hồi xác nhận tiếp nhận trong thời hạn tối đa <strong>02 ngày làm việc</strong>.</li>
<li><strong>Xác minh &amp; ngăn chặn tạm thời:</strong> Kiểm tra nhật ký hệ thống, làm rõ nguyên nhân và tạm dừng các hoạt động xử lý/chia sẻ dữ liệu liên quan đến nội dung khiếu nại.</li>
<li><strong>Giải quyết &amp; khắc phục:</strong> Thông báo kết quả xử lý, thực hiện xóa, chỉnh sửa, khắc phục hậu quả và thỏa thuận bồi thường thiệt hại thực tế (nếu lỗi phát sinh từ phía Hộ kinh doanh) trong thời hạn tối đa <strong>15 ngày làm việc</strong> kể từ ngày tiếp nhận đủ thông tin xác minh.</li>
<li><strong>Quyền khiếu nại lên cơ quan nhà nước có thẩm quyền:</strong> Trường hợp không đồng ý với kết quả giải quyết, khách hàng có quyền khiếu nại, tố cáo đến <strong>Cục An ninh mạng và phòng, chống tội phạm sử dụng công nghệ cao (A05 — Bộ Công an)</strong>, <strong>Ủy ban Cạnh tranh Quốc gia (Bộ Công Thương)</strong> hoặc khởi kiện tại Tòa án nhân dân có thẩm quyền theo quy định pháp luật Việt Nam.</li>
</ol>

<h2>12. Đầu mối phụ trách bảo vệ dữ liệu cá nhân, liên hệ và cập nhật chính sách</h2>
<ul>
<li><strong>Đơn vị chịu trách nhiệm:</strong> HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN (MST / Mã số HKD: 079177011195)</li>
<li><strong>Giấy chứng nhận ĐKHKD:</strong> Đăng ký lần đầu ngày <strong>27/04/2016</strong>; thay đổi lần thứ 2 ngày <strong>17/11/2026</strong>; Nơi cấp: <strong>Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</strong></li>
<li><strong>Đầu mối tiếp nhận yêu cầu bảo vệ dữ liệu cá nhân:</strong> Bộ phận Pháp lý &amp; Bảo vệ Dữ liệu — Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan</li>
<li><strong>Địa chỉ nhận văn bản:</strong> 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</li>
<li><strong>Hotline / Zalo:</strong> 0942 958 091 (8h00 – 17h00 hằng ngày)</li>
<li><strong>Email:</strong> ' . $email_esc . '</li>
</ul>
<p><strong>Cập nhật chính sách:</strong> Hộ kinh doanh có thể điều chỉnh nội dung chính sách này để phù hợp với thay đổi của pháp luật hoặc nâng cấp kỹ thuật. Phiên bản mới luôn ghi rõ ngày hiệu lực và được công khai tại <strong>https://nexxi.vn/chinh-sach-bao-mat/</strong>. Nếu phát sinh mục đích thu thập hoặc xử lý dữ liệu mới nằm ngoài phạm vi đã được đồng ý, NEXXI sẽ thông báo rõ ràng và xin sự đồng ý hợp lệ của Quý khách trước khi áp dụng.</p>

<hr>
<h2>13. English Privacy &amp; Personal Data Protection Summary</h2>
<blockquote>
<p><strong>Privacy &amp; Personal Data Protection Compliance Notice (Version 2.3 — Effective December 29, 2026 — Vietnam Law 2026):</strong><br>
<strong>https://nexxi.vn</strong> (brand: <strong>NEXXI – Nexxi Kids Fashion</strong>) is a domestic Vietnam e-commerce store owned and operated by <strong>AI LOAN KIDS FASHION HOUSEHOLD BUSINESS (Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan)</strong>, Tax ID / Household Business Reg. No. <strong>079177011195</strong> (initial registration: <strong>April 27, 2016</strong>; 2nd amendment: <strong>November 17, 2026</strong>; issued by the <strong>Division of Economy, Infrastructure and Urban Affairs of Tan Son Nhi Ward, Ho Chi Minh City</strong>), headquartered at <strong>40 Phan Chu Trinh, Tan Son Nhi Ward, Ho Chi Minh City, Vietnam</strong>. We sell and deliver domestically within Vietnam only and do not conduct cross-border sales. This website is directed at <strong>adult purchasers aged 18 and older</strong> and complies with Vietnam&rsquo;s <strong>Law on Personal Data Protection No. 91/2025/QH15</strong>, <strong>Decree No. 356/2025/ND-CP</strong>, <strong>Law on Protection of Consumers&rsquo; Rights No. 19/2023/QH15</strong>, and <strong>Law on E-Commerce No. 122/2025/QH15</strong>.</p>
<p><strong>Children&rsquo;s Privacy:</strong> Under Vietnamese law, children are persons under 16 years of age; we also observe Meta Business Tools Terms and COPPA standards regarding children under 13. This website is not directed at children, does not permit children to register accounts or place orders, and does not collect or store child profile PII (such as child names, birthdays, or body measurements) on our servers; our garment size guide operates locally in the browser. Under Article 24(2) of Law No. 91/2025/QH15, any disclosure of private personal information involving a child aged 7 or older requires dual consent from both the legal guardian and the child.</p>
<p><strong>Strict Opt-In CMP (1:1 Equal Choice), Server-Side Consent Logs &amp; Self-Service DSAR:</strong> Core website data, orders, self-hosted web fonts, and local member avatars are hosted in Vietnam (Mat Bao); Jetpack Stats, WooCommerce Analytics (stats.wp.com), Gravatar, and external Google Fonts (including Elementor Google Fonts) are disabled. An equal-choice 1:1 <strong>Cookie Consent Manager (CMP)</strong> (<em>Accept All</em> | <em>Reject Non-Essential</em> | <em>Customize</em>) and persistent footer <strong>Cookie Preferences</strong> control (<code>#cookie-settings</code>) block all non-essential analytics and advertising scripts (Meta Pixel <code>3331438223710770</code>, server-side Meta CAPI, Google Tag <code>GT-NNXM2DLF</code> with <code>window[&lsquo;ga-disable-*&rsquo;]</code> enforcement on rejection/withdrawal, and WooCommerce Order Attribution / Sourcebuster) by default until opt-in, honor browser <code>GPC</code> and <code>DNT</code> signals, and automatically clear non-essential cookies upon rejection or withdrawal. Checkout email (including COD orders) and account registration phone number are required solely to send order confirmations, coordinate domestic delivery, and support after-sales exchanges/returns. Account registration, checkout, contact, and product review forms use un-prechecked 18+ consent checkboxes (with optional, non-mandatory marketing consent at checkout and no footer email newsletter form). Consent choices for both guests and logged-in users are recorded in server-side audit logs (<code>nexxi_consent_logs</code> with anonymous <code>consent_id</code> and salted SHA-256 IP/User-Agent hashes) alongside order/user/review consent metadata under Article 9(3) of Law No. 91/2025/QH15. Order tracking metadata and default WooCommerce technical fields (<code>_customer_ip_address</code>, <code>_customer_user_agent</code>) are automatically purged via WP-Cron after 90 days. Logged-in members can initiate self-service data export or erasure directly from <code>/tai-khoan/#quyen-rieng-tu</code> within Article 5 Decree No. 356/2025/ND-CP SLAs.</p>
<p><strong>Consent-Gated Third Parties &amp; Cross-Border Notice:</strong> Personal data may be accessed by domestic Vietnamese shipping carriers, Pancake POS, Zalo warehouse notifications (with masked phone numbers and masked street addresses), Vietnamese banks (for customer-requested refunds), Mat Bao Vietnam hosting, customer support email (' . $email_esc . '), and—strictly upon customer opt-in—analytics/advertising platforms (<strong>Meta Platforms, Inc.</strong> via Meta Pixel &amp; consent-gated server-side Conversions API, and <strong>Google LLC</strong> via Google Tag). Certain technology providers operate international servers outside Vietnam; hashed identifiers remain protected personal data under Article 12(1), and cross-border processing follows Articles 20, 21, 22, and 38 of Law No. 91/2025/QH15 and guidance from competent Vietnamese authorities. For privacy inquiries, data export/erasure, or opt-out, use the footer <strong>Cookie Preferences</strong> button, visit <code>/tai-khoan/#quyen-rieng-tu</code>, or contact <strong>' . $email_esc . '</strong> / <strong>+84 942 958 091</strong>.</p>
</blockquote>',
		),
		'dieu-khoan-su-dung' => array(
			'title'   => 'Điều Khoản Sử Dụng & Mua Hàng',
			'content' => '<p><strong>Hiệu lực từ ngày 29/12/2026.</strong> Chào mừng Quý phụ huynh và Đối tác đến với website thương mại điện tử chính thức <strong>https://nexxi.vn</strong> (Thương hiệu <strong>NEXXI – Nexxi Kids Fashion</strong>), thuộc quyền sở hữu và vận hành của <strong>HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</strong>.</p>

<h2>1. Thông tin đơn vị chủ quản &amp; phạm vi hoạt động</h2>
<ul>
<li><strong>Đơn vị sở hữu website:</strong> HỘ KINH DOANH THỜI TRANG TRẺ EM ÁI LOAN</li>
<li><strong>Loại hình pháp lý:</strong> Hộ kinh doanh</li>
<li><strong>Mã số thuế (MST) / Mã số HKD:</strong> 079177011195</li>
<li><strong>Giấy chứng nhận ĐKHKD:</strong> Đăng ký lần đầu ngày <strong>27/04/2016</strong>; thay đổi lần thứ 2 ngày <strong>17/11/2026</strong></li>
<li><strong>Nơi cấp:</strong> Phòng Kinh tế, Hạ tầng và Đô thị Tân Sơn Nhì - TP. Hồ Chí Minh</li>
<li><strong>Địa chỉ trụ sở chính:</strong> 40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</li>
<li><strong>Phạm vi bán hàng:</strong> Chỉ bán hàng và giao nhận hàng hóa nội địa trong lãnh thổ Việt Nam, không bán hàng xuyên biên giới.</li>
<li><strong>Thông báo Bộ Công Thương:</strong> <a href="https://online.gov.vn/nen-tang/7e10ce7d-19e7-47bc-a785-5cf68d3a1247" target="_blank" rel="noopener noreferrer">Hồ sơ đã công bố trên Cổng thông tin quản lý hoạt động thương mại điện tử (online.gov.vn)</a></li>
<li><strong>Kênh hỗ trợ chính thức:</strong> Hotline/Zalo <strong>0942 958 091</strong> (8h00 – 17h00 hằng ngày) | Email: <strong>' . $email_esc . '</strong></li>
</ul>

<h2>2. Điều kiện chủ thể giao dịch (Từ đủ 18 tuổi trở lên)</h2>
<ul>
<li>Website <strong>https://nexxi.vn</strong> cung cấp dịch vụ mua bán hàng hóa trực tuyến nội địa Việt Nam cho <strong>khách hàng là cá nhân từ đủ 18 tuổi trở lên</strong> có đầy đủ năng lực hành vi dân sự theo quy định pháp luật Việt Nam, hoặc tổ chức/đại lý kinh doanh hợp pháp tại Việt Nam.</li>
<li>Khi đặt mua hàng hóa trên website, khách hàng xác nhận mình đáp ứng điều kiện độ tuổi giao dịch và chịu trách nhiệm về tính chính xác của thông tin người nhận, số điện thoại và địa chỉ giao hàng nhằm phục vụ việc thực hiện hợp đồng mua bán.</li>
<li>Việc thu thập, xử lý dữ liệu cá nhân nằm ngoài phạm vi thực hiện hợp đồng mua bán luôn tuân thủ nguyên tắc tự nguyện, đồng ý tách biệt cho từng mục đích theo <strong>Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15</strong> và không áp đặt điều kiện bắt buộc khi mua hàng.</li>
</ul>

<h2>3. Quy trình đặt hàng, giá bán, thanh toán &amp; 6 ưu đãi chính thức</h2>
<ul>
<li>Giá bán niêm yết trên website tính bằng Đồng Việt Nam (VNĐ). Mọi chi tiết sản phẩm, bảng mã size tham khảo và tổng giá trị thanh toán đều hiển thị minh bạch tại trang sản phẩm, giỏ hàng và bước xác nhận đơn hàng theo <strong>Luật Thương mại điện tử số 122/2025/QH15</strong> và <strong>Luật Bảo vệ quyền lợi người tiêu dùng số 19/2023/QH15</strong>.</li>
<li><strong>6 chương trình ưu đãi chính thức đồng bộ trên website https://nexxi.vn:</strong>
<ul>
<li><strong>Giảm giá lên đến 40%</strong> theo mức ưu đãi niêm yết trên từng sản phẩm.</li>
<li><strong>Freeship cho toàn bộ đơn hàng</strong> đặt mua trực tiếp trên website trong phạm vi nội địa Việt Nam.</li>
<li><strong>Đổi trả trong vòng 15 ngày</strong> kể từ ngày nhận hàng.</li>
<li><strong>Mua 2 sản phẩm giảm thêm 5%.</strong></li>
<li><strong>Mua 3 sản phẩm giảm thêm 7%.</strong></li>
<li><strong>Mua 4 sản phẩm giảm thêm 10%.</strong></li>
</ul>
</li>
<li><strong>Đồng kiểm khi nhận hàng (COD):</strong> Quý khách có quyền mở kiện hàng kiểm tra đúng mẫu mã, kích cỡ và số lượng sản phẩm trước khi thanh toán cho nhân viên giao hàng.</li>
</ul>

<h2>4. Chính sách giao hàng &amp; đổi trả trong vòng 15 ngày</h2>
<ul>
<li><strong>Giao hàng nội địa Việt Nam:</strong> Thời gian giao hàng dự kiến từ 1–2 ngày làm việc tại nội thành TP.HCM và 3–5 ngày làm việc tại các tỉnh thành khác trên toàn quốc (xem chi tiết tại <a href="/van-chuyen/">Chính sách vận chuyển</a>).</li>
<li><strong>Đổi trả trong vòng 15 ngày:</strong> Hỗ trợ đổi mã size hoặc đổi mẫu trong vòng 15 ngày kể từ khi nhận hàng đối với sản phẩm còn nguyên tem mác, chưa qua giặt tẩy; hỗ trợ đổi sản phẩm mới hoặc hoàn tiền đầy đủ giá trị sản phẩm nếu có lỗi sản xuất hoặc giao chưa đúng mô tả (xem chi tiết tại <a href="/doi-tra/">Chính sách đổi trả 15 ngày</a>).</li>
</ul>

<h2>5. Bảo vệ dữ liệu cá nhân, quyền lợi người tiêu dùng &amp; giải quyết khiếu nại</h2>
<ul>
<li>Mọi hoạt động xử lý và bảo vệ thông tin khách hàng trên <strong>https://nexxi.vn</strong> tuân thủ <strong>Luật Bảo vệ dữ liệu cá nhân số 91/2025/QH15</strong>, <strong>Nghị định số 356/2025/NĐ-CP</strong> và <strong>Luật Bảo vệ quyền lợi người tiêu dùng số 19/2023/QH15</strong>. Chi tiết về phân loại dữ liệu, 06 nhóm quyền của chủ thể dữ liệu và cơ chế từ chối quảng cáo được công bố tại <a href="/chinh-sach-bao-mat/">Chính sách bảo mật thông tin &amp; quyền riêng tư</a>.</li>
<li>Mọi thắc mắc hoặc khiếu nại phát sinh trong quá trình mua sắm sẽ được Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan tiếp nhận qua Hotline/Zalo <strong>0942 958 091</strong> (8h00 – 17h00), Email <strong>' . $email_esc . '</strong> hoặc trực tiếp tại <strong>40 Phan Chu Trinh, Phường Tân Sơn Nhì, Thành phố Hồ Chí Minh</strong>, ưu tiên giải quyết nhanh chóng trên tinh thần thương lượng thiện chí. Trường hợp không đạt được thỏa thuận, các bên có quyền đưa tranh chấp ra cơ quan quản lý nhà nước hoặc Tòa án nhân dân có thẩm quyền tại Việt Nam giải quyết theo quy định pháp luật.</li>
</ul>

<hr>
<blockquote>
<p><strong>Adult-Only Domestic E-Commerce Terms Summary:</strong> <strong>https://nexxi.vn</strong> is owned and operated by <strong>AI LOAN KIDS FASHION HOUSEHOLD BUSINESS (Hộ Kinh Doanh Thời Trang Trẻ Em Ái Loan)</strong>, Tax ID / Household Business Reg. No. <strong>079177011195</strong> (initial registration: April 27, 2016; 2nd amendment: November 17, 2026; issued by the Division of Economy, Infrastructure and Urban Affairs of Tan Son Nhi Ward, Ho Chi Minh City), 40 Phan Chu Trinh, Tan Son Nhi Ward, Ho Chi Minh City, Vietnam. Sales and deliveries operate domestically within Vietnam only and are intended for adults aged 18 and older (parents, legal guardians, and wholesale buyers). Orders are governed by Vietnam&rsquo;s Law on E-Commerce No. 122/2025/QH15 and Law on Protection of Consumers&rsquo; Rights No. 19/2023/QH15, while personal data processing is separately governed by our <a href="/chinh-sach-bao-mat/">Privacy &amp; Personal Data Protection Policy</a> under Law No. 91/2025/QH15.</p>
</blockquote>',
		),
		'yeu-thich' => array(
			'title'   => 'Danh Sách Yêu Thích',
			'content' => '',
		),
	);
}

/**
 * Status of the page that owns a slug: 'publish', another status (draft,
 * private, pending, future) or '' when the slug is free. Trashed pages do not
 * count: WordPress renames their slug to "slug__trashed", so the link is broken.
 */
function nexxi_kids_page_slug_status( $slug ) {
	$found = get_posts( array( 'post_type' => 'page', 'name' => $slug, 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'numberposts' => 1, 'suppress_filters' => true ) );
	return $found ? $found[0]->post_status : '';
}

/** Create missing pages; returns array( created slugs, unpublished slugs ). */
function nexxi_kids_ensure_pages() {
	$created = array();
	$hidden = array();
	foreach ( nexxi_kids_default_pages() as $slug => $page ) {
		$status = nexxi_kids_page_slug_status( $slug );
		if ( 'publish' === $status ) { continue; }
		if ( $status ) { $hidden[] = $slug; continue; } // Never publish or edit the owner's own draft/private page.
		$id = wp_insert_post( array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_name'    => $slug,
			'post_title'   => $page['title'],
			'post_content' => $page['content'],
			'post_author'  => get_current_user_id(),
		), true );
		if ( is_wp_error( $id ) ) { continue; }
		// Another post may already own the slug (e.g. a trashed page restored later): keep the link working.
		if ( get_post_field( 'post_name', $id ) !== $slug ) { wp_update_post( array( 'ID' => $id, 'post_name' => $slug ) ); }
		$created[] = $slug;
	}
	return array( $created, $hidden );
}

/**
 * One-time idempotent DB sync (Theme v1.1.26 / Policy v2.3): updates all 6 legal & info pages
 * with full Household Business Registration (GPKD) metadata and Privacy Policy v2.3 (30s Summary,
 * Guest + Member server-side consent logs, self-service DSAR, review/contact opt-in disclosures).
 */
function nexxi_kids_sync_legal_pages_v23_once() {
	if ( 'done' === get_option( 'nexxi_p2b_legal_v231_db_sync' ) ) {
		return;
	}
	if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ( function_exists( 'wp_doing_cron' ) && wp_doing_cron() ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( get_transient( 'nexxi_p2b_legal_v231_sync_lock' ) ) {
		return;
	}
	set_transient( 'nexxi_p2b_legal_v231_sync_lock', '1', 60 );

	$defs        = nexxi_kids_default_pages();
	$legal_slugs = array( 'chinh-sach-bao-mat', 'dieu-khoan-su-dung', 'doi-tra', 'van-chuyen', 'lien-he', 'gioi-thieu' );
	foreach ( $legal_slugs as $slug ) {
		if ( ! isset( $defs[ $slug ] ) ) {
			continue;
		}
		$page = get_page_by_path( $slug, OBJECT, 'page' );
		if ( ! $page instanceof WP_Post ) {
			continue;
		}
		$current     = (string) $page->post_content;
		$needs_sync  = ( false === strpos( $current, '27/04/2016' ) || false === strpos( $current, '17/11/2026' ) );
		if ( 'chinh-sach-bao-mat' === $slug && ( false === strpos( $current, 'Phiên bản 2.3' ) || false === strpos( $current, '_customer_ip_address' ) ) ) {
			$needs_sync = true;
		}
		if ( $needs_sync ) {
			wp_update_post(
				array(
					'ID'           => (int) $page->ID,
					'post_title'   => $defs[ $slug ]['title'],
					'post_content' => $defs[ $slug ]['content'],
				)
			);
			clean_post_cache( (int) $page->ID );
			do_action( 'litespeed_purge_post', (int) $page->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		}
	}

	update_option( 'nexxi_p2b_legal_v231_db_sync', 'done', true );
	update_option( 'nexxi_p2b_legal_v23_db_sync', 'done', true );
	update_option( 'nexxi_p2b_privacy_v22_db_sync', 'done', true );
	delete_transient( 'nexxi_p2b_legal_v231_sync_lock' );
}
add_action( 'init', 'nexxi_kids_sync_legal_pages_v23_once', 26 );

function nexxi_kids_maybe_setup_pages() {
	if ( ! current_user_can( 'publish_pages' ) ) { return; }
	if ( NEXXI_KIDS_PAGES_VERSION !== get_option( 'nexxi_kids_pages_version' ) ) {
		list( $created ) = nexxi_kids_ensure_pages();
		update_option( 'nexxi_kids_pages_version', NEXXI_KIDS_PAGES_VERSION, false );
		if ( $created ) {
			flush_rewrite_rules( false );
			set_transient( 'nexxi_kids_pages_created', $created, HOUR_IN_SECONDS );
		}
	}
}
add_action( 'admin_init', 'nexxi_kids_maybe_setup_pages' );
add_action( 'after_switch_theme', static function () { delete_option( 'nexxi_kids_pages_version' ); } );

function nexxi_kids_pages_notice() {
	if ( ! current_user_can( 'publish_pages' ) ) { return; }
	$created = get_transient( 'nexxi_kids_pages_created' );
	if ( $created ) {
		delete_transient( 'nexxi_kids_pages_created' );
		$links = array();
		foreach ( $created as $slug ) {
			$page = get_page_by_path( $slug );
			if ( $page ) { $links[] = '<a href="' . esc_url( get_edit_post_link( $page->ID ) ) . '">' . esc_html( get_the_title( $page ) ) . '</a>'; }
		}
		echo '<div class="notice notice-success is-dismissible"><p><strong>NEXXI Kids:</strong> đã tạo các trang còn thiếu: ' . wp_kses_post( implode( ', ', $links ) ) . '. Mẹ có thể sửa nội dung trong trình soạn thảo, khung giao diện vẫn theo thiết kế NEXXI.</p></div>';
	}
}
add_action( 'admin_notices', 'nexxi_kids_pages_notice' );
