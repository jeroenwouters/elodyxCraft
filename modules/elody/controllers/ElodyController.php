<?php
namespace modules\elody\controllers;

use Craft;
use craft\web\Controller;
use yii\web\Response;
use yii\web\BadRequestHttpException;

class ElodyController extends Controller
{
    /**
     * We willen dat Clover dit kan oproepen zonder login,
     * dus we laten 'manifest' anoniem toe.
     */
    protected array|int|bool $allowAnonymous = ['manifest'];

    /**
     * /actions/elody/search
     * (mag ingelogd vereisen, dat is oké)
     */
    public function actionSearch(): Response
    {
        $query = trim((string)Craft::$app->getRequest()->getParam('q', ''));
        if ($query === '') {
            return $this->asJson(['items' => []]);
        }

        $cfg       = Craft::$app->getConfig()->getConfigFromFile('elody');
        $apiUrl    = rtrim((string)($cfg['apiBase'] ?? ''), '/');
        $token     = (string)($cfg['apiToken'] ?? '');
        $iiifBase  = rtrim((string)($cfg['iiifBase'] ?? ''), '/');
        $thumbW    = (int)($cfg['thumbWidth'] ?? 200);

        $payload = [
            ['type' => 'type', 'value' => 'media', 'match_exact' => true],
            [
                'type' => 'text',
                'key' => ['vliz:1|properties.title.value'],
                'value' => $query,
                'match_exact' => false,
            ],
        ];

        try {
            $client = Craft::createGuzzleClient([
                'base_uri' => $apiUrl,
                'timeout'  => 10,
                'headers'  => [
                    'Authorization' => 'Bearer ' . $token,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ],
            ]);

            $response = $client->post('/entities/filter', ['json' => $payload]);
            $json     = json_decode((string)$response->getBody(), true) ?: [];
            $results  = $json['results'] ?? [];

            $items = [];
            foreach ($results as $r) {
                $uuid = $r['id'] ?? $r['_id'] ?? null;
                if (!$uuid) {
                    continue;
                }

                $title = $uuid;
                if (!empty($r['metadata']) && is_array($r['metadata'])) {
                    foreach ($r['metadata'] as $meta) {
                        if (($meta['key'] ?? null) === 'title' && !empty($meta['value'])) {
                            $title = (string)$meta['value'];
                            break;
                        }
                    }
                }

                $thumb   = null;
                $thumbId = $r['primary_thumbnail_id'] ?? null;
                if ($thumbId) {
                    $thumb = $this->resolveMediafileThumb(
                        $client,
                        $uuid,
                        $thumbId,
                        $iiifBase,
                        $thumbW
                    );
                }

                $items[] = [
                    'uuid'        => $uuid,
                    'title'       => $title,
                    'thumb'       => $thumb,
                    'mediafileId' => $thumbId,
                ];
            }

            return $this->asJson(['items' => $items]);

        } catch (\Throwable $e) {
            Craft::error('Elody search failed: ' . $e->getMessage(), __METHOD__);

            return $this->asJson([
                'error'   => true,
                'message' => $e->getMessage(),
                'items'   => [],
            ]);
        }
    }

    /**
     * /actions/elody/manifest?id=<uuid>
     * Proxy IIIF manifest via Craft => same-origin voor Clover.
     */
    public function actionManifest(): Response
    {
        $request = Craft::$app->getRequest();

        $entityId = $request->getQueryParam('id');
        if (!$entityId) {
            throw new BadRequestHttpException('Missing "id" query parameter');
        }

        // Upstream DAMS IIIF-manifest endpoint
        $upstreamUrl = 'http://dashboard-vliz-dams:4001/api/iiif-manifest/' . rawurlencode($entityId);

        // Optioneel bearer token uit .env
        $token = getenv('ELODY_STATIC_TOKEN');

        $clientConfig = [
            'timeout' => 5,
        ];

//         if ($token) {
//             $clientConfig['headers'] = [
//                 'Authorization' => 'Bearer ' . $token,
//                 'Accept'        => 'application/ld+json',
//             ];
//         }

        $guzzle = Craft::createGuzzleClient($clientConfig);
        $upstreamResponse = $guzzle->get($upstreamUrl);

        $status = $upstreamResponse->getStatusCode();
        $body   = (string)$upstreamResponse->getBody();
        $ctype  = $upstreamResponse->getHeaderLine('Content-Type');

        $response = Craft::$app->getResponse();
        $response->statusCode = $status;
        $response->getHeaders()
            ->set('Content-Type', $ctype ?: 'application/ld+json; charset=utf-8')
            ->set('Cross-Origin-Resource-Policy', 'same-origin');

        $old = 'http://dashboard-vliz-dams:4001/api/iiif/';
        $new = 'http://dashboard.vliz-dams.localhost:8000/api/iiif/';
        $updated = str_replace($old, $new, $body);

        $response->content = $updated;
        return $response;
    }

    /**
     * Helper: haal thumbnail URL (IIIF) op
     */
    private function resolveMediafileThumb($client, string $entityId, string $mediaId, string $iiifBase, int $thumbW): ?string
    {
        try {
            $mediaResp = $client->get("/entities/{$mediaId}/mediafiles?non_public=1");
            $mediaJson = json_decode((string)$mediaResp->getBody(), true) ?: [];

            $filename = $mediaJson['display_filename'] ?? $mediaJson['filename'] ?? null;
            if ($filename && $iiifBase) {
                return rtrim($iiifBase, '/') . '/'
                    . $filename
                    . '/full/,' . $thumbW . '/0/default.jpg';
            }
        } catch (\Throwable $subErr) {
            Craft::warning("Elody mediafile fetch failed for {$entityId}: " . $subErr->getMessage(), __METHOD__);
        }

        return null;
    }
}