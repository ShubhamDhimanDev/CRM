<?php

namespace App\Modules\Assistant\Mcp\Tools;

use App\Modules\Assistant\Data\PanelResult;
use App\Modules\Assistant\Enums\ActionKind;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\UploadedFile;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Upload a small file: an image such as the logo, which replaces the current one, or a CSV file to import. For a larger file, send the person to the page in the CRM instead.')]
#[IsDestructive(false)]
class UploadToAdmin extends AdminTool
{
    /**
     * Base64 of a file of 2 MB, the panel's own limit.
     */
    private const int MAX_LENGTH = 2_800_000;

    public function schema(JsonSchema $schema): array
    {
        return [
            ...parent::schema($schema),
            'file_name' => $schema->string()->description('The file name with its extension, for example logo.png.')->required(),
            'fields' => $schema->object()->description('The other values of the form, by field name, as describe-admin-action shows them. Leave out when there are none.'),
            'content' => $schema->string()->description('The file, base64 encoded.')->required(),
        ];
    }

    public function handle(Request $request): Response
    {
        $encoded = $request->get('content');
        $name = $request->get('file_name');

        if (! is_string($encoded) || ! is_string($name) || strlen($encoded) > self::MAX_LENGTH) {
            return $this->respond(PanelResult::failure('Send a file name and at most 2 MB of base64 content.'));
        }

        $content = base64_decode($encoded, true);

        if ($content === false || $content === '') {
            return $this->respond(PanelResult::failure('The content is not valid base64.'));
        }

        $path = (string) tempnam(sys_get_temp_dir(), 'crm-upload-');

        try {
            file_put_contents($path, $content);

            // "test" marks a file that did not come from an HTTP upload.
            return $this->respond($this->runAs(ActionKind::Upload, $request, $this->map($request, 'fields'), files: ['file' => new UploadedFile($path, basename($name), test: true)]));
        } finally {
            @unlink($path);
        }
    }
}
