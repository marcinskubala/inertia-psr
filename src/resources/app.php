<?php

declare(strict_types=1);

use MaskuLabs\InertiaPsr\Ssr\Response;
use Yiisoft\Json\Json;

/** @var array $page **/
/** @var Response|null $ssrResponse **/
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <title>MaskuLabs/InertiaPsr</title>
    <!-- Include frontend assets here.
         Production: add the built JavaScript file.
         Development with Vite: include @vite/client and the application entry script. -->
    <?= $ssrResponse?->head ?? '' ?>
</head>
<body>
    <?php if ($ssrResponse !== null): ?>
        <?php echo $ssrResponse->body ?>
    <?php else: ?>
        <script type="application/json" data-page="app">
            <?php echo Json::encode($page, \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_HEX_TAG) ?>
        </script>
        <div id="app"></div>
    <?php endif ?>
</body>
</html>
