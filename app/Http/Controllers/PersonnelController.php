<?php

namespace App\Http\Controllers;

use App\Models\Personnel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PersonnelController extends Controller
{
    const PHOTO_SIZE = 600; // px, square

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));

        $personnel = Personnel::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('service_number', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('first_name', 'like', "%{$q}%")))
            ->when($request->filled('unit'), fn ($query) => $query->where('unit', $request->query('unit')))
            ->when($request->filled('status'), fn ($query) => $query->where('status', $request->query('status')))
            ->orderBy('last_name')->orderBy('first_name')
            ->paginate(25)
            ->withQueryString();

        return view('personnel.index', ['personnel' => $personnel, 'units' => Personnel::units()]);
    }

    public function create()
    {
        return view('personnel.form', ['person' => new Personnel(['status' => 'active']), 'units' => Personnel::units()]);
    }

    public function store(Request $request)
    {
        $person = new Personnel;
        $this->fill($request, $person);

        return redirect()->route('personnel.show', $person)->with('status', 'Personnel record created.');
    }

    public function show(Personnel $personnel)
    {
        return view('personnel.show', ['person' => $personnel]);
    }

    public function edit(Personnel $personnel)
    {
        return view('personnel.form', ['person' => $personnel, 'units' => Personnel::units()]);
    }

    public function update(Request $request, Personnel $personnel)
    {
        $this->fill($request, $personnel);

        return redirect()->route('personnel.show', $personnel)->with('status', 'Personnel record updated.');
    }

    /** Soft delete: the record and its audit history stay in the database. */
    public function destroy(Personnel $personnel)
    {
        $personnel->delete();

        return redirect()->route('personnel.index')->with('status', 'Personnel record deleted.');
    }

    /** Photos and signatures live on the private disk; only logged-in users can see them. */
    public function file(Personnel $personnel, string $kind)
    {
        $path = $personnel->{$kind.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600']);
    }

    private function fill(Request $request, Personnel $person): void
    {
        $data = $request->validate([
            ...Personnel::rules($person->exists ? $person : null),
            'status' => ['required', Rule::in(array_keys(Personnel::STATUSES))],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'signature' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        unset($data['photo'], $data['signature']);
        $data['consent_at'] = $request->boolean('consent') ? ($person->consent_at ?? now()) : null;
        $person->fill($data);

        $replaced = [];
        if ($request->hasFile('photo')) {
            $replaced[] = $this->storeFile($person, 'photo_path', $this->squarePhoto($request->file('photo')), 'jpg');
        }
        if ($request->hasFile('signature')) {
            $file = $request->file('signature');
            $replaced[] = $this->storeFile($person, 'signature_path', $file->getContent(), $file->extension());
        }

        $person->save();

        // Delete old files only after the record points at the new ones.
        Storage::disk('local')->delete(array_filter($replaced));
    }

    /** @return string|null the old path, to delete after saving */
    private function storeFile(Personnel $person, string $column, string $contents, string $ext): ?string
    {
        $old = $person->{$column};
        $path = 'personnel/'.Str::uuid().'.'.$ext;
        Storage::disk('local')->put($path, $contents);
        $person->{$column} = $path;

        return $old;
    }

    // ponytail: center crop only, no crop UI. Add a JS cropper if officers upload uncentered photos.
    private function squarePhoto(UploadedFile $file): string
    {
        $src = @imagecreatefromstring($file->getContent());
        if (! $src) {
            throw ValidationException::withMessages(['photo' => 'The photo could not be read. Save it again as JPG or PNG and upload it.']);
        }

        // Phone photos store rotation in EXIF instead of rotating the pixels.
        // Without PHP's exif extension the photo is kept as is (enable extension=exif in php.ini).
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) : 1;
        $src = match ($orientation) {
            3 => imagerotate($src, 180, 0),
            6 => imagerotate($src, -90, 0),
            8 => imagerotate($src, 90, 0),
            default => $src,
        };

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $dst = imagecreatetruecolor(self::PHOTO_SIZE, self::PHOTO_SIZE);
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::PHOTO_SIZE, self::PHOTO_SIZE, $side, $side);

        ob_start();
        imagejpeg($dst, null, 90);

        return ob_get_clean();
    }
}
