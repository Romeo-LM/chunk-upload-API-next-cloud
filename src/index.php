<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <title>Upload chunké Nextcloud</title>
    <style>
        #progress-container {
            width: 100%;
            background: #eee;
            border-radius: 5px;
            margin-top: 20px;
        }

        #progress-bar {
            width: 0%;
            height: 25px;
            background: #4caf50;
            border-radius: 5px;
            text-align: center;
            color: white;
            line-height: 25px;
            transition: width 0.2s;
        }

        #log {
            font-family: monospace;
            margin-top: 10px;
        }
    </style>
</head>

<body>

    <input type="file" id="file">
    <button onclick="start()">Uploader</button>

    <div style="width:100%;background:#eee;margin-top:10px">
        <div id="bar" style="width:0%;height:25px;background:#4caf50;color:#fff;text-align:center">
            0%
        </div>
    </div>


    <script>
        const CHUNK_SIZE = 2 * 1024 * 1024;
        const MAX_PARALLEL = 4;
        const MAX_RETRY = 5;

        let file, uploadId, totalChunks;
        let uploaded = new Set();
        let queue = [];
        let active = 0;

        /* ---------- UTILS ---------- */
        function saveState() {
            localStorage.setItem('upload_' + uploadId, JSON.stringify({
                fileName: file.name,
                size: file.size,
                uploaded: [...uploaded]
            }));
        }

        function loadState(id) {
            const data = localStorage.getItem('upload_' + id);
            return data ? JSON.parse(data) : null;
        }

        function updateBar() {
            const percent = Math.round((uploaded.size / totalChunks) * 100);
            const bar = document.getElementById('bar');
            bar.style.width = percent + '%';
            bar.innerText = percent + '%';
        }

        /* ---------- UPLOAD ---------- */
        function start() {
            file = document.getElementById('file').files[0];
            if (!file) return alert('Aucun fichier');

            uploadId = 'wp_' + file.size + '_' + file.name;
            totalChunks = Math.ceil(file.size / CHUNK_SIZE);

            const saved = loadState(uploadId);
            if (saved) {
                uploaded = new Set(saved.uploaded);
            }

            queue = [];
            for (let i = 0; i < totalChunks; i++) {
                if (!uploaded.has(i)) queue.push(i);
            }

            pump();
        }

        function pump() {
            while (active < MAX_PARALLEL && queue.length) {
                const index = queue.shift();
                active++;

                sendChunk(index)
                    .then(() => {
                        uploaded.add(index);
                        saveState();
                        updateBar();
                    })
                    .catch(() => queue.push(index))
                    .finally(() => {
                        active--;
                        if (queue.length === 0 && active === 0 && uploaded.size === totalChunks) {
                            finalize();
                        } else {
                            pump();
                        }
                    });
            }
        }


        /* ---------- SEND CHUNK WITH RETRY ---------- */
        function sendChunk(index, attempt = 1) {
            return new Promise((resolve, reject) => {
                const start = index * CHUNK_SIZE;
                const end = Math.min(start + CHUNK_SIZE, file.size);
                const chunk = file.slice(start, end);

                const form = new FormData();
                form.append('uploadId', uploadId);
                form.append('chunkIndex', index);
                form.append('totalChunks', totalChunks);
                form.append('fileName', file.name);
                form.append('chunk', chunk);

                fetch('upload.php', {
                        method: 'POST',
                        body: form
                    })
                    .then(r => r.ok ? resolve() : Promise.reject())
                    .catch(() => {
                        if (attempt >= MAX_RETRY) return reject();
                        const delay = Math.pow(2, attempt) * 500;
                        setTimeout(() => {
                            sendChunk(index, attempt + 1).then(resolve).catch(reject);
                        }, delay);
                    });
            });
        }

        /* ---------- FINALIZE ---------- */
        function finalize() {
            fetch('finalize.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    uploadId,
                    fileName: file.name
                })
            }).then(() => {
                localStorage.removeItem('upload_' + uploadId);
                alert('Upload terminé ✅');
            });
        }
    </script>

</body>