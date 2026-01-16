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

    <h3>Upload en cours…</h3>

    <div id="progress-container">
        <div id="progress-bar">0%</div>
    </div>

    <div id="log"></div>

    <script>
        function updateProgress(percent, message) {
            const bar = document.getElementById('progress-bar');
            bar.style.width = percent + '%';
            bar.innerText = percent + '%';

            if (message) {
                document.getElementById('log').innerHTML += message + "<br>";
            }
        }
    </script>

    <?php include __DIR__ . "/chunck.php" ?>

</body>