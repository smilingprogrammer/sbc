<?php

namespace App\Http\Controllers;

use App\Models\BuyerProject;
use App\Models\MaterialRequest;
use Brick\Math\BigInteger;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BuyerProjectController extends Controller
{
    public function index(Request $request): View
    {
        $projects = $this->projects($request)->latest('id')->paginate(20);

        return view('projects.index', compact('projects'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:180']]);
        $project = BuyerProject::create($data + ['buyer_id' => $request->user()->id]);

        return to_route('buyer.projects.show', $project);
    }

    public function show(Request $request, int $project): View
    {
        $project = $this->projects($request)->findOrFail($project);
        $lines = $project->lines()->latest('id')->paginate(20);
        $estimate = BigInteger::zero();
        $unpricedLines = 0;

        foreach ($project->lines()->select('quantity', 'estimated_unit_minor')->cursor() as $line) {
            if ($line->estimated_unit_minor === null) {
                $unpricedLines++;

                continue;
            }

            $estimate = $estimate->plus(BigInteger::of($line->estimated_unit_minor)->multipliedBy($line->quantity));
        }
        [$naira, $kobo] = $estimate->quotientAndRemainder(100);
        $estimateTotal = '₦'.preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', (string) $naira);
        if (! $kobo->isZero()) {
            $estimateTotal .= '.'.str_pad((string) $kobo, 2, '0', STR_PAD_LEFT);
        }

        return view('projects.show', compact('project', 'lines', 'estimateTotal', 'unpricedLines'));
    }

    public function addLine(Request $request, int $project): RedirectResponse
    {
        $project = $this->projects($request)->findOrFail($project);
        $project->lines()->create($this->lineData($request->all()));

        return to_route('buyer.projects.show', $project)->with('status', 'Material added to the bill of quantities.');
    }

    public function revise(Request $request, int $project, int $line): RedirectResponse
    {
        $project = $this->projects($request)->findOrFail($project);
        $revision = (int) $request->validate(['revision' => ['required', 'integer', 'min:0']])['revision'];
        $data = $this->lineData($request->all());

        DB::transaction(function () use ($project, $line, $revision, $data) {
            $line = $project->lines()->lockForUpdate()->findOrFail($line);
            if ($line->material_request_id || $line->revision !== $revision) {
                throw ValidationException::withMessages(['revision' => 'This line changed or has already been sent to sourcing. Review its current details.']);
            }

            $history = $line->revision_history ?? [];
            $history[] = $line->only(['material', 'specification', 'quantity', 'unit', 'estimated_unit_minor', 'revision']) + ['revised_at' => now()->toIso8601String()];
            $line->fill($data)->forceFill(['revision_history' => $history, 'revision' => $revision + 1])->save();
        }, 3);

        return to_route('buyer.projects.show', $project)->with('status', 'Material line revised.');
    }

    public function import(Request $request, int $project): RedirectResponse
    {
        $project = $this->projects($request)->findOrFail($project);
        $file = $request->validate(['csv' => ['required', 'file', 'extensions:csv', 'max:512']])['csv'];
        $handle = fopen($file->getPathname(), 'rb');
        $rows = [];

        try {
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (is_array($header) && is_string($header[0])) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            if ($header !== self::CSV_COLUMNS) {
                throw ValidationException::withMessages(['csv' => 'Use the CSV column headings from the project export.']);
            }

            for ($number = 2; ($row = fgetcsv($handle, 0, ',', '"', '')) !== false; $number++) {
                if ($row === [null]) {
                    continue;
                }
                if (count($rows) >= 200 || count($row) !== count(self::CSV_COLUMNS)
                    || ! mb_check_encoding($row, 'UTF-8')) {
                    throw ValidationException::withMessages(['csv' => "Check row $number. Use UTF-8, five columns and up to 200 material lines."]);
                }
                $data = array_combine(self::CSV_COLUMNS, array_map(fn (?string $value) => trim($value ?? ''), $row));
                try {
                    $rows[] = $this->lineData($data);
                } catch (ValidationException $exception) {
                    throw ValidationException::withMessages(['csv' => "Row $number: ".collect($exception->errors())->flatten()->first()]);
                }
            }
        } finally {
            fclose($handle);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['csv' => 'Add at least one material line to the CSV.']);
        }
        DB::transaction(fn () => $project->lines()->createMany($rows), 3);

        return to_route('buyer.projects.show', $project)->with('status', count($rows).' material lines imported.');
    }

    public function export(Request $request, int $project): StreamedResponse
    {
        $project = $this->projects($request)->findOrFail($project);

        return response()->streamDownload(function () use ($project) {
            $output = fopen('php://output', 'wb');
            fputcsv($output, self::CSV_COLUMNS, ',', '"', '');
            foreach ($project->lines()->orderBy('id')->cursor() as $line) {
                $price = $line->estimated_unit_minor;
                fputcsv($output, [
                    $this->csvText($line->material), $this->csvText($line->specification), $line->quantity,
                    $this->csvText($line->unit),
                    $price === null ? '' : intdiv($price, 100).'.'.str_pad((string) ($price % 100), 2, '0', STR_PAD_LEFT),
                ], ',', '"', '');
            }
            fclose($output);
        }, 'project-'.$project->id.'-boq.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    private const CSV_COLUMNS = ['material', 'specification', 'quantity', 'unit', 'estimated_unit_price'];

    private function csvText(string $value): string
    {
        return preg_match('/^[\p{Z}\x00-\x20]*[=+@\-＝＋＠－]/u', $value) ? "'".$value : $value;
    }

    private function lineData(array $input): array
    {
        $data = Validator::make($input, [
            'material' => ['required', 'string', 'max:180'],
            'specification' => ['required', 'string', 'max:3000'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000000'],
            'unit' => ['required', 'string', 'max:32'],
            'estimated_unit_price' => ['nullable', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'],
        ])->validate();

        $price = $data['estimated_unit_price'] ?? null;
        unset($data['estimated_unit_price']);
        $data['estimated_unit_minor'] = null;
        if ($price !== null && $price !== '') {
            [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
            $data['estimated_unit_minor'] = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        }

        return $data;
    }

    public function requestMaterial(Request $request, int $project, int $line): RedirectResponse
    {
        $project = $this->projects($request)->findOrFail($project);
        $data = $request->validate([
            'destination' => ['required', 'string', 'max:255'],
            'revision' => ['required', 'integer', 'min:0'],
            'needed_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ]);

        $material = DB::transaction(function () use ($project, $line, $data, $request) {
            $line = $project->lines()->lockForUpdate()->findOrFail($line);
            if ($line->material_request_id) {
                return MaterialRequest::findOrFail($line->material_request_id);
            }

            $revision = $data['revision'] ?? null;
            if ($revision !== null && (int) $revision !== $line->revision) {
                throw ValidationException::withMessages(['revision' => 'This material line changed. Review the current specification and quantity before requesting it.']);
            }
            unset($data['revision']);
            $material = MaterialRequest::create($line->only(['material', 'specification', 'quantity', 'unit']) + $data + [
                'buyer_id' => $request->user()->id,
            ]);
            $line->forceFill(['material_request_id' => $material->id])->save();

            return $material;
        }, 3);

        return to_route('buyer.material-requests.show', $material)->with('status', 'Sourcing request linked to your project.');
    }

    private function projects(Request $request): Builder
    {
        return BuyerProject::query()->where('buyer_id', $request->user()->id);
    }
}
