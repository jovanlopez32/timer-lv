<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\TaskType;
use App\Models\TaskTypeImage;
use DOMCdataSection;
use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMProcessingInstruction;
use DOMXPath;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TaskTypeController extends Controller
{
    /**
     * Tags kept in the instructions HTML. Anything else is unwrapped so pasted
     * content keeps its text without dragging unknown markup into the builder.
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'ul', 'ol', 'li',
        'a', 'h2', 'h3', 'blockquote', 'pre', 'code',
    ];

    /**
     * Tags whose content is discarded entirely instead of unwrapped.
     */
    private const DROPPED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed', 'form', 'input',
        'meta', 'link', 'svg', 'img',
    ];

    public function index(): Response
    {
        return Inertia::render('admin/TaskTypes', [
            'taskTypes' => TaskType::query()
                ->with(['brand:id,name,color', 'images'])
                ->ordered()
                ->get()
                ->map(fn (TaskType $taskType) => [
                    'id' => $taskType->id,
                    'name' => $taskType->name,
                    'brand_id' => $taskType->brand_id,
                    'brand' => $taskType->brand?->name,
                    'brand_color' => $taskType->brand?->color,
                    'position' => $taskType->position,
                    'instructions' => $taskType->instructions,
                    'keywords' => $taskType->keywords ?? [],
                    'agent_notes_enabled' => $taskType->agent_notes_enabled,
                    'images' => $taskType->images->map(fn (TaskTypeImage $image) => [
                        'id' => $image->id,
                        'url' => $image->url(),
                        'name' => $image->name,
                    ])->all(),
                    'created_at' => $taskType->created_at?->toIso8601String(),
                ]),
            'brands' => Brand::query()
                ->orderBy('name')
                ->get(['id', 'name', 'color']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateTaskType($request);

        $taskType = TaskType::create([
            'brand_id' => $data['brand_id'],
            'name' => $data['name'],
            'position' => $this->nextPosition((int) $data['brand_id']),
            'instructions' => $this->sanitizeInstructions($data['instructions'] ?? null),
            'keywords' => $this->normalizeKeywords($data['keywords'] ?? null),
            'agent_notes_enabled' => (bool) ($data['agent_notes_enabled'] ?? false),
        ]);

        $this->storeImages($taskType, $request->file('images', []));

        return redirect()->route('task-types.index');
    }

    public function update(Request $request, TaskType $taskType): RedirectResponse
    {
        $data = $this->validateTaskType($request, $taskType);

        $brandChanged = (int) $data['brand_id'] !== $taskType->brand_id;

        $taskType->update([
            'brand_id' => $data['brand_id'],
            'name' => $data['name'],
            'position' => $brandChanged
                ? $this->nextPosition((int) $data['brand_id'])
                : $taskType->position,
            'instructions' => $this->sanitizeInstructions($data['instructions'] ?? null),
            'keywords' => $this->normalizeKeywords($data['keywords'] ?? null),
            'agent_notes_enabled' => (bool) ($data['agent_notes_enabled'] ?? false),
        ]);

        $this->storeImages($taskType, $request->file('images', []));

        return redirect()->route('task-types.index');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:task_types,id'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach (array_values($data['ids']) as $index => $id) {
                TaskType::whereKey($id)->update(['position' => $index + 1]);
            }
        });

        return redirect()->route('task-types.index');
    }

    public function destroy(Request $request, TaskType $taskType): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        $taskType->load('images');
        $taskType->images->each(fn (TaskTypeImage $image) => $image->deleteFile());
        $taskType->delete();

        return redirect()->route('task-types.index');
    }

    public function destroyImage(TaskType $taskType, TaskTypeImage $image): RedirectResponse
    {
        abort_if($image->task_type_id !== $taskType->id, 404);

        $image->deleteFile();
        $image->delete();

        return redirect()->route('task-types.index');
    }

    /**
     * @return array{brand_id: int, name: string, instructions?: string|null, keywords?: array<int, string|null>, agent_notes_enabled?: bool, images?: array<int, UploadedFile>}
     */
    private function validateTaskType(Request $request, ?TaskType $taskType = null): array
    {
        return $request->validate([
            'brand_id' => ['required', 'integer', 'exists:brands,id'],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('task_types', 'name')
                    ->ignore($taskType?->id)
                    ->where(fn ($q) => $q->where('brand_id', $request->input('brand_id'))),
            ],
            'instructions' => ['nullable', 'string', 'max:20000'],
            'keywords' => ['nullable', 'array', 'max:25'],
            'keywords.*' => ['nullable', 'string', 'max:120'],
            'agent_notes_enabled' => ['sometimes', 'boolean'],
            'images' => ['nullable', 'array'],
            'images.*' => ['image', 'max:5120'],
        ]);
    }

    /**
     * Agents copy keywords verbatim, so keep them tidy: trimmed, empty ones
     * dropped, duplicates (case-insensitive) removed, null when none remain.
     *
     * @param  array<int, string|null>|null  $keywords
     * @return array<int, string>|null
     */
    private function normalizeKeywords(?array $keywords): ?array
    {
        $clean = collect($keywords ?? [])
            ->map(fn ($keyword) => is_string($keyword) ? trim($keyword) : null)
            ->filter()
            ->unique(fn (string $keyword) => mb_strtolower($keyword))
            ->values()
            ->all();

        return $clean === [] ? null : $clean;
    }

    private function nextPosition(int $brandId): int
    {
        return (int) TaskType::query()->where('brand_id', $brandId)->max('position') + 1;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function storeImages(TaskType $taskType, array $files): void
    {
        $position = (int) $taskType->images()->max('position');

        foreach ($files as $file) {
            $path = $file->store('task-types', 'public');

            if (! is_string($path)) {
                continue;
            }

            $taskType->images()->create([
                'path' => $path,
                'name' => $file->getClientOriginalName(),
                'position' => ++$position,
            ]);
        }
    }

    /**
     * Keep the builder HTML predictable: only a small whitelist of tags and
     * links survive, everything else is unwrapped or dropped.
     */
    private function sanitizeInstructions(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        $document->loadHTML(
            '<?xml encoding="UTF-8"><div id="instructions-root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD,
        );

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = (new DOMXPath($document))
            ->query('//div[@id="instructions-root"]')
            ?->item(0);

        if (! $root instanceof DOMElement) {
            return null;
        }

        $this->cleanChildren($root);

        $output = '';

        foreach ($root->childNodes as $child) {
            $output .= (string) $document->saveHTML($child);
        }

        $output = trim($output);

        return $output === '' ? null : $output;
    }

    private function cleanChildren(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment
                || $child instanceof DOMProcessingInstruction
                || $child instanceof DOMCdataSection) {
                $node->removeChild($child);

                continue;
            }

            if (! $child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);

            if (in_array($tag, self::DROPPED_TAGS, true)) {
                $node->removeChild($child);

                continue;
            }

            $this->cleanChildren($child);

            if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }

                $node->removeChild($child);

                continue;
            }

            $this->cleanAttributes($child, $tag);
        }
    }

    private function cleanAttributes(DOMElement $element, string $tag): void
    {
        $href = $tag === 'a' ? $element->getAttribute('href') : '';

        while ($element->attributes->length > 0) {
            $attribute = $element->attributes->item(0);

            if (! $attribute instanceof \DOMAttr) {
                break;
            }

            $element->removeAttributeNode($attribute);
        }

        if ($tag === 'a' && preg_match('#^(https?://|mailto:)#i', $href) === 1) {
            $element->setAttribute('href', $href);
            $element->setAttribute('target', '_blank');
            $element->setAttribute('rel', 'noopener noreferrer');
        }
    }
}
