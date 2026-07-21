<?php
// SEO Tarama Aracı - Ana Sayfa

function scanSEO($url) {
    $results = [];
    $errors = [];
    $warnings = [];
    $success = [];

    // URL doğrulama
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return ['error' => 'Geçersiz URL'];
    }

    // Sayfayı çek
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HEADER => true
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $headerSize = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response, 0, $headerSize);
    $html = substr($response, $headerSize);
    $info = curl_getinfo($ch);
    curl_close($ch);

    if (!$response) {
        return ['error' => 'Sayfaya erişilemedi'];
    }

    // Response time
    $results['response_time'] = round($info['total_time'] * 1000);
    $results['page_size'] = strlen($html);
    $results['http_code'] = $httpCode;

    // HTML parse
    $dom = new DOMDocument();
    @$dom->loadHTML($html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
    $xpath = new DOMXPath($dom);

    // Title
    $titleNodes = $xpath->query('//title');
    $title = $titleNodes->length > 0 ? trim($titleNodes->item(0)->textContent) : '';
    $results['title'] = $title;
    $results['title_length'] = mb_strlen($title);

    if (empty($title)) {
        $errors[] = 'Title etiketi bulunamadı';
    } elseif ($results['title_length'] < 30) {
        $warnings[] = 'Title çok kısa (' . $results['title_length'] . ' karakter, minimum 30)';
    } elseif ($results['title_length'] > 60) {
        $warnings[] = 'Title çok uzun (' . $results['title_length'] . ' karakter, maksimum 60)';
    } else {
        $success[] = 'Title uzunluğu ideal (' . $results['title_length'] . ' karakter)';
    }

    // Meta Description
    $metaDesc = $xpath->query('//meta[@name="description"]');
    $description = $metaDesc->length > 0 ? trim($metaDesc->item(0)->getAttribute('content')) : '';
    $results['meta_description'] = $description;
    $results['meta_desc_length'] = mb_strlen($description);

    if (empty($description)) {
        $errors[] = 'Meta description bulunamadı';
    } elseif ($results['meta_desc_length'] < 120) {
        $warnings[] = 'Meta description çok kısa';
    } elseif ($results['meta_desc_length'] > 160) {
        $warnings[] = 'Meta description çok uzun';
    } else {
        $success[] = 'Meta description uzunluğu ideal';
    }

    // Meta Keywords
    $metaKeywords = $xpath->query('//meta[@name="keywords"]');
    $keywords = $metaKeywords->length > 0 ? trim($metaKeywords->item(0)->getAttribute('content')) : '';
    $results['meta_keywords'] = $keywords;
    if (empty($keywords)) {
        $warnings[] = 'Meta keywords etiketi bulunamadı';
    }

    // H1 Tags
    $h1Nodes = $xpath->query('//h1');
    $results['h1_count'] = $h1Nodes->length;
    $results['h1_texts'] = [];
    foreach ($h1Nodes as $h1) {
        $results['h1_texts'][] = trim($h1->textContent);
    }
    if ($results['h1_count'] === 0) {
        $errors[] = 'H1 etiketi bulunamadı';
    } elseif ($results['h1_count'] > 1) {
        $warnings[] = 'Birden fazla H1 etiketi var (' . $results['h1_count'] . ')';
    } else {
        $success[] = 'Tek H1 etiketi mevcut';
    }

    // H2 Tags
    $h2Nodes = $xpath->query('//h2');
    $results['h2_count'] = $h2Nodes->length;

    // Images without alt
    $imgNodes = $xpath->query('//img');
    $totalImages = $imgNodes->length;
    $imagesWithoutAlt = 0;
    foreach ($imgNodes as $img) {
        if (empty($img->getAttribute('alt'))) {
            $imagesWithoutAlt++;
        }
    }
    $results['total_images'] = $totalImages;
    $results['images_without_alt'] = $imagesWithoutAlt;
    if ($imagesWithoutAlt > 0) {
        $warnings[] = "$imagesWithoutAlt resimde alt etiketi eksik (Toplam: $totalImages)";
    } else if ($totalImages > 0) {
        $success[] = 'Tüm resimlerde alt etiketi mevcut';
    }

    // Links
    $linkNodes = $xpath->query('//a[@href]');
    $totalLinks = $linkNodes->length;
    $internalLinks = 0;
    $externalLinks = 0;
    $brokenLinks = 0;
    $parseUrl = parse_url($url);
    $domain = $parseUrl['host'];

    foreach ($linkNodes as $link) {
        $href = $link->getAttribute('href');
        if (strpos($href, '://') !== false) {
            if (strpos($href, $domain) !== false) $internalLinks++;
            else $externalLinks++;
        } elseif ($href[0] === '/' || $href[0] === '#') {
            $internalLinks++;
        }
    }
    $results['total_links'] = $totalLinks;
    $results['internal_links'] = $internalLinks;
    $results['external_links'] = $externalLinks;

    // Canonical
    $canonical = $xpath->query('//link[@rel="canonical"]');
    $results['canonical'] = $canonical->length > 0 ? $canonical->item(0)->getAttribute('href') : '';
    if (empty($results['canonical'])) {
        $warnings[] = 'Canonical etiketi bulunamadı';
    } else {
        $success[] = 'Canonical etiketi mevcut';
    }

    // Open Graph
    $ogTitle = $xpath->query('//meta[@property="og:title"]');
    $ogDesc = $xpath->query('//meta[@property="og:description"]');
    $ogImage = $xpath->query('//meta[@property="og:image"]');
    $results['og_title'] = $ogTitle->length > 0;
    $results['og_description'] = $ogDesc->length > 0;
    $results['og_image'] = $ogImage->length > 0;

    if (!$results['og_title'] || !$results['og_description'] || !$results['og_image']) {
        $warnings[] = 'Open Graph etiketleri eksik';
    } else {
        $success[] = 'Open Graph etiketleri tam';
    }

    // Twitter Card
    $twitterCard = $xpath->query('//meta[@name="twitter:card"]');
    $results['twitter_card'] = $twitterCard->length > 0;
    if (!$results['twitter_card']) {
        $warnings[] = 'Twitter Card etiketi bulunamadı';
    } else {
        $success[] = 'Twitter Card mevcut';
    }

    // Robots meta
    $robots = $xpath->query('//meta[@name="robots"]');
    $results['robots'] = $robots->length > 0 ? $robots->item(0)->getAttribute('content') : '';

    // Structured Data (JSON-LD)
    $jsonLd = $xpath->query('//script[@type="application/ld+json"]');
    $results['structured_data'] = $jsonLd->length > 0;
    if (!$results['structured_data']) {
        $warnings[] = 'Yapılandırılmış veri (JSON-LD) bulunamadı';
    } else {
        $success[] = 'Yapılandırılmış veri mevcut';
    }

    // Hreflang
    $hreflang = $xpath->query('//link[@rel="alternate"][@hreflang]');
    $results['hreflang'] = $hreflang->length > 0;

    // Charset
    $charset = $xpath->query('//meta[@charset]');
    $results['charset'] = $charset->length > 0;

    // Viewport
    $viewport = $xpath->query('//meta[@name="viewport"]');
    $results['viewport'] = $viewport->length > 0;
    if (!$results['viewport']) {
        $errors[] = 'Viewport meta etiketi bulunamadı (mobil uyumluluk)';
    }

    // SEO Score hesapla
    $totalChecks = count($success) + count($warnings) + count($errors);
    $score = $totalChecks > 0 ? round((count($success) / $totalChecks) * 100) : 0;

    return [
        'url' => $url,
        'results' => $results,
        'errors' => $errors,
        'warnings' => $warnings,
        'success' => $success,
        'score' => $score,
        'score_grade' => $score >= 80 ? 'A' : ($score >= 60 ? 'B' : ($score >= 40 ? 'C' : 'D'))
    ];
}

// Analiz isteği
$scanResult = null;
if (isset($_GET['url']) && !empty($_GET['url'])) {
    $scanResult = scanSEO($_GET['url']);
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SEO Tarama Aracı</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', sans-serif;
            background: linear-gradient(135deg, #0f0c29, #302b63, #24243e);
            min-height: 100vh;
            padding: 30px 20px;
        }
        .container { max-width: 900px; margin: 0 auto; }
        .header { text-align: center; margin-bottom: 40px; }
        .header h1 { color: #fff; font-size: 32px; margin-bottom: 8px; }
        .header p { color: rgba(255,255,255,0.4); font-size: 15px; }
        .search-box {
            background: rgba(255,255,255,0.05);
            backdrop-filter: blur(20px);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 30px;
        }
        .search-box form { display: flex; gap: 12px; }
        .search-box input {
            flex: 1; padding: 14px 18px; font-size: 15px; color: #fff;
            background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.15);
            border-radius: 10px; outline: none;
        }
        .search-box input:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59,130,246,0.2); }
        .search-box input::placeholder { color: rgba(255,255,255,0.3); }
        .search-box button {
            padding: 14px 28px; font-size: 15px; font-weight: 600;
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            border: none; border-radius: 10px; color: #fff; cursor: pointer;
        }
        .search-box button:hover { transform: translateY(-2px); box-shadow: 0 10px 30px rgba(59,130,246,0.3); }

        .score-card {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            padding: 30px;
            text-align: center;
            margin-bottom: 24px;
        }
        .score-circle {
            width: 120px; height: 120px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 16px; font-size: 36px; font-weight: 800;
            border: 4px solid;
        }
        .score-circle.grade-A { color: #2ecc71; border-color: #2ecc71; background: rgba(46,204,113,0.1); }
        .score-circle.grade-B { color: #f39c12; border-color: #f39c12; background: rgba(243,156,18,0.1); }
        .score-circle.grade-C { color: #e67e22; border-color: #e67e22; background: rgba(230,126,34,0.1); }
        .score-circle.grade-D { color: #e74c3c; border-color: #e74c3c; background: rgba(231,76,60,0.1); }
        .score-label { color: rgba(255,255,255,0.5); font-size: 14px; }

        .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 24px; }
        .info-item {
            background: rgba(255,255,255,0.05); border-radius: 12px; padding: 16px; text-align: center;
        }
        .info-value { color: #fff; font-size: 22px; font-weight: 700; }
        .info-label { color: rgba(255,255,255,0.4); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-top: 4px; }

        .results-section {
            background: rgba(255,255,255,0.05);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            margin-bottom: 16px;
            overflow: hidden;
        }
        .results-header {
            padding: 16px 20px; font-weight: 600; font-size: 15px;
            display: flex; align-items: center; gap: 10px;
            cursor: pointer;
        }
        .results-body { padding: 0 20px 16px; }
        .result-item {
            padding: 10px 0; border-bottom: 1px solid rgba(255,255,255,0.04);
            display: flex; align-items: flex-start; gap: 10px;
        }
        .result-item:last-child { border: none; }
        .result-icon { font-size: 16px; margin-top: 2px; flex-shrink: 0; }
        .result-text { color: rgba(255,255,255,0.7); font-size: 14px; }

        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .detail-card {
            background: rgba(255,255,255,0.05); border-radius: 12px; padding: 16px;
        }
        .detail-label { color: rgba(255,255,255,0.4); font-size: 11px; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 8px; }
        .detail-value { color: #fff; font-size: 14px; word-break: break-all; }
        .detail-value.title { font-weight: 600; font-size: 16px; }

        .error-box {
            background: rgba(231,76,60,0.1); border: 1px solid rgba(231,76,60,0.2);
            border-radius: 12px; padding: 16px; color: #e74c3c; text-align: center;
        }

        @media (max-width: 576px) {
            .search-box form { flex-direction: column; }
            .header h1 { font-size: 24px; }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1><i class="bi bi-search"></i> SEO Tarama Aracı</h1>
            <p>Web sitenizin SEO analizini yapın</p>
        </div>

        <div class="search-box">
            <form method="GET">
                <input type="url" name="url" placeholder="https://example.com" value="<?= sanitize($_GET['url'] ?? '') ?>" required>
                <button type="submit">Tara</button>
            </form>
        </div>

        <?php if ($scanResult && isset($scanResult['error'])): ?>
            <div class="error-box"><?= $scanResult['error'] ?></div>
        <?php elseif ($scanResult): ?>
            <div class="score-card">
                <div class="score-circle grade-<?= $scanResult['score_grade'] ?>">
                    <?= $scanResult['score'] ?>
                </div>
                <div class="score-label">SEO Skoru — Not: <?= $scanResult['score_grade'] ?></div>
                <div style="color:rgba(255,255,255,0.4);font-size:13px;margin-top:8px;"><?= $scanResult['url'] ?></div>
            </div>

            <div class="info-grid">
                <div class="info-item">
                    <div class="info-value"><?= $scanResult['results']['http_code'] ?></div>
                    <div class="info-label">HTTP Kodu</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= $scanResult['results']['response_time'] ?>ms</div>
                    <div class="info-label">Yanıt Süresi</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= round($scanResult['results']['page_size'] / 1024) ?>KB</div>
                    <div class="info-label">Sayfa Boyutu</div>
                </div>
                <div class="info-item">
                    <div class="info-value"><?= $scanResult['results']['total_links'] ?></div>
                    <div class="info-label">Toplam Link</div>
                </div>
            </div>

            <div class="detail-grid">
                <div class="detail-card">
                    <div class="detail-label">Title (<?= $scanResult['results']['title_length'] ?> karakter)</div>
                    <div class="detail-value title"><?= sanitize($scanResult['results']['title'] ?: 'Boş') ?></div>
                </div>
                <div class="detail-card">
                    <div class="detail-label">Meta Description (<?= $scanResult['results']['meta_desc_length'] ?> karakter)</div>
                    <div class="detail-value"><?= sanitize($scanResult['results']['meta_description'] ?: 'Boş') ?></div>
                </div>
                <div class="detail-card">
                    <div class="detail-label">H1 Etiketleri (<?= $scanResult['results']['h1_count'] ?> adet)</div>
                    <div class="detail-value"><?= $scanResult['results']['h1_texts'] ? implode(', ', array_map('sanitize', $scanResult['results']['h1_texts'])) : 'Yok' ?></div>
                </div>
                <div class="detail-card">
                    <div class="detail-label">Resimler</div>
                    <div class="detail-value"><?= $scanResult['results']['total_images'] ?> toplam, <?= $scanResult['results']['images_without_alt'] ?> eksik alt</div>
                </div>
                <div class="detail-card">
                    <div class="detail-label">Link Analizi</div>
                    <div class="detail-value"><?= $scanResult['results']['internal_links'] ?> dahili, <?= $scanResult['results']['external_links'] ?> harici</div>
                </div>
                <div class="detail-card">
                    <div class="detail-label">Teknik</div>
                    <div class="detail-value">
                        Canonical: <?= $scanResult['results']['canonical'] ? '✓' : '✗' ?> |
                        OG: <?= ($scanResult['results']['og_title'] && $scanResult['results']['og_description']) ? '✓' : '✗' ?> |
                        Twitter: <?= $scanResult['results']['twitter_card'] ? '✓' : '✗' ?> |
                        JSON-LD: <?= $scanResult['results']['structured_data'] ? '✓' : '✗' ?>
                    </div>
                </div>
            </div>

            <?php if (!empty($scanResult['success'])): ?>
            <div class="results-section">
                <div class="results-header" style="color:#2ecc71;"><i class="bi bi-check-circle"></i> Başarılı (<?= count($scanResult['success']) ?>)</div>
                <div class="results-body">
                    <?php foreach ($scanResult['success'] as $item): ?>
                    <div class="result-item">
                        <span class="result-icon" style="color:#2ecc71;">✓</span>
                        <span class="result-text"><?= $item ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($scanResult['warnings'])): ?>
            <div class="results-section">
                <div class="results-header" style="color:#f39c12;"><i class="bi bi-exclamation-triangle"></i> Uyarılar (<?= count($scanResult['warnings']) ?>)</div>
                <div class="results-body">
                    <?php foreach ($scanResult['warnings'] as $item): ?>
                    <div class="result-item">
                        <span class="result-icon" style="color:#f39c12;">⚠</span>
                        <span class="result-text"><?= $item ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($scanResult['errors'])): ?>
            <div class="results-section">
                <div class="results-header" style="color:#e74c3c;"><i class="bi bi-x-circle"></i> Hatalar (<?= count($scanResult['errors']) ?>)</div>
                <div class="results-body">
                    <?php foreach ($scanResult['errors'] as $item): ?>
                    <div class="result-item">
                        <span class="result-icon" style="color:#e74c3c;">✗</span>
                        <span class="result-text"><?= $item ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        <?php else: ?>
            <div style="text-align:center;padding:60px 20px;">
                <div style="font-size:60px;margin-bottom:16px;">🔍</div>
                <div style="color:rgba(255,255,255,0.4);font-size:16px;">Bir URL girerek SEO analizi başlatın</div>
                <div style="color:rgba(255,255,255,0.2);font-size:13px;margin-top:8px;">Title, Meta, H1, Resimler, Linkler ve daha fazlası</div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
