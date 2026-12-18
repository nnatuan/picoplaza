<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Văn bản xác nhận #<?php echo htmlspecialchars($doc['ccode']); ?> — PICO PLAZA</title>
    <script src="https://cdn.jsdelivr.net/npm/pdf-lib@1.17.1/dist/pdf-lib.min.js"></script>
    <script>
    if (typeof PDFLib === 'undefined') {
        document.write('<script src="https://unpkg.com/pdf-lib@1.17.1/dist/pdf-lib.min.js"><\/script>');
    }
    </script>
    <style>
        html, body { margin:0; padding:0; height:100%; background:#0f172a; font-family: Arial, sans-serif; overflow:hidden; }
        .topbar { height:48px; background:#1e293b; color:#fff; display:flex; align-items:center; justify-content:space-between; padding:0 16px; border-bottom:1px solid #334155; box-sizing:border-box; }
        .topbar .title { font-size:14px; font-weight:700; color:#f8fafc; }
        .topbar .btn-dl { background:#16a34a; color:#fff; text-decoration:none; padding:7px 14px; border-radius:6px; font-size:13px; font-weight:700; }
        .viewer-wrap { height:calc(100% - 48px); width:100%; display:flex; align-items:center; justify-content:center; color:#cbd5e1; }
        iframe { width:100%; height:100%; border:none; }
    </style>
</head>
<body>
    <div class="topbar">
        <div class="title">Hồ sơ #<?php echo htmlspecialchars($doc['ccode']); ?> — Bản xác nhận đã đóng dấu</div>
        <a id="btnDl" href="<?php echo base_url($doc['cfile_path']); ?>" download class="btn-dl">Tải về máy</a>
    </div>
    <div class="viewer-wrap" id="viewerWrap">Đang đóng dấu xác nhận ĐÃ DUYỆT...</div>

    <script>
    function generateRedStampDataUrl(docCode, approvedDate) {
        var canvas = document.createElement('canvas');
        var dpr = 2, stampW = 260, stampH = 110;
        canvas.width = stampW * dpr;
        canvas.height = stampH * dpr;
        var ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        function rr(x, y, w, h, r, fill, stroke) {
            ctx.beginPath();
            ctx.moveTo(x + r, y); ctx.lineTo(x + w - r, y); ctx.quadraticCurveTo(x + w, y, x + w, y + r);
            ctx.lineTo(x + w, y + h - r); ctx.quadraticCurveTo(x + w, y + h, x + w - r, y + h);
            ctx.lineTo(x + r, y + h); ctx.quadraticCurveTo(x, y + h, x, y + h - r);
            ctx.lineTo(x, y + r); ctx.quadraticCurveTo(x, y, x + r, y); ctx.closePath();
            if (fill) ctx.fill(); if (stroke) ctx.stroke();
        }
        ctx.fillStyle = 'rgba(254, 242, 242, 0.55)'; rr(4, 4, stampW - 8, stampH - 8, 8, true, false);
        ctx.strokeStyle = '#c5221f'; ctx.lineWidth = 2.8; rr(4, 4, stampW - 8, stampH - 8, 8, false, true);
        ctx.lineWidth = 1.1; rr(9, 9, stampW - 18, stampH - 18, 5, false, true);

        ctx.fillStyle = '#c5221f'; ctx.font = 'bold 11px Arial, sans-serif';
        ctx.textAlign = 'center'; ctx.textBaseline = 'middle';
        ctx.fillText('BAN QUẢN LÝ PICO PLAZA', stampW / 2, 25);
        ctx.lineWidth = 0.8; ctx.beginPath(); ctx.moveTo(20, 36); ctx.lineTo(stampW - 20, 36); ctx.stroke();
        ctx.font = 'bold 21px Arial, sans-serif'; ctx.lineWidth = 0.5;
        ctx.strokeText('★ ĐÃ DUYỆT ★', stampW / 2, 58); ctx.fillText('★ ĐÃ DUYỆT ★', stampW / 2, 58);
        ctx.beginPath(); ctx.moveTo(20, 78); ctx.lineTo(stampW - 20, 78); ctx.stroke();
        ctx.font = 'bold 9.5px Arial, sans-serif';
        ctx.fillText('#' + docCode + '  •  NGÀY: ' + approvedDate, stampW / 2, 91);
        return canvas.toDataURL('image/png');
    }

    (async function() {
        var rawUrl = '<?php echo base_url($doc["cfile_path"]); ?>';
        var docCode = '<?php echo htmlspecialchars($doc["ccode"]); ?>';
        var approvedDate = '<?php echo !empty($doc["ddate_completed"]) ? date("d/m/Y", strtotime($doc["ddate_completed"])) : date("d/m/Y"); ?>';
        var saveUrl = '<?php echo base_url("doc_portal/ajax_save_approved_file"); ?>';
        var wrap = document.getElementById('viewerWrap');
        var btnDl = document.getElementById('btnDl');

        try {
            var res = await fetch(rawUrl);
            if (!res.ok) throw new Error('Fetch failed');
            var buffer = await res.arrayBuffer();
            var pdfDoc = await PDFLib.PDFDocument.load(buffer, { ignoreEncryption: true });
            var b64 = generateRedStampDataUrl(docCode, approvedDate).split(',')[1];
            var bin = atob(b64);
            var bytes = new Uint8Array(bin.length);
            for (var i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
            var stampImg = await pdfDoc.embedPng(bytes.buffer);
            var pages = pdfDoc.getPages();
            if (pages.length > 0) {
                var p = pages[0], sz = p.getSize();
                p.drawImage(stampImg, {
                    x: sz.width - 132 - 16,
                    y: sz.height - 50 - 8,
                    width: 132,
                    height: 50,
                    opacity: 0.95,
                    rotate: PDFLib.degrees(-1.5)
                });
            }
            var stampedBytes = await pdfDoc.save();
            var blob = new Blob([stampedBytes], { type: 'application/pdf' });
            var blobUrl = URL.createObjectURL(blob);
            wrap.innerHTML = '<iframe src="' + blobUrl + '"></iframe>';
            btnDl.href = blobUrl;
            btnDl.download = 'Ho_so_xac_nhan_' + docCode + '.pdf';

            var fd = new FormData();
            fd.append('code', docCode);
            fd.append('stamped_file', blob, 'Ho_so_xac_nhan_' + docCode + '.pdf');
            fetch(saveUrl, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: fd }).catch(function(){});
        } catch (e) {
            wrap.innerHTML = '<iframe src="' + rawUrl + '"></iframe>';
        }
    })();
    </script>
</body>
</html>
