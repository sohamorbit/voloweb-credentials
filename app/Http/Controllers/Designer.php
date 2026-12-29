<?php

namespace App\Http\Controllers;

use App\Support\Portal;
use App\Support\Renderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class Designer
{
    public function index()
    {
        return view('templates', ['rows' => DB::table('certificate_templates')->orderBy('id')->get()]);
    }

    public function edit(int $id)
    {
        return view('editor', ['item' => Portal::layout($id)]);
    }

    public function bg(int $id)
    {
        $p = Portal::layout($id)['background'];
        abort_unless($p, 404);

        return response()->file(Portal::asset($p));
    }

    public static function validateDesign(array $d, int $id): array
    {
        $a = Validator::make($d, [
            'name' => ['required', 'string', 'max:100', Rule::unique('certificate_templates')->ignore($id)],
            'paper' => 'required|regex:/^#[0-9a-fA-F]{6}$/D',
            'width' => 'required|integer|between:100,500',
            'height' => 'required|integer|between:100,500',
            'elements' => 'required|array|max:80',
            'elements.*' => 'array:kind,x,y,w,h,size,color,font,align,text',
            'elements.*.kind' => 'required|in:logo,signature,qr,text,block,border,date,body,duration,url,id,message,issuer,website,name,designation,signer,position,title',
            'elements.*.color' => 'required|regex:/^#[0-9a-fA-F]{6}$/D',
            'elements.*.font' => 'required|in:Sans,Serif,Bold,Display,Strong,Medium,Formal',
            'elements.*.align' => 'required|in:center,left,right',
            'elements.*.x' => 'required|numeric|min:0',
            'elements.*.y' => 'required|numeric|min:0',
            'elements.*.w' => 'required|numeric|min:0.1',
            'elements.*.h' => 'required|numeric|min:0.1',
            'elements.*.size' => 'required|numeric|between:0.1,110',
            'elements.*.text' => 'nullable|string|max:600',
        ])->validate();
        $missing = array_diff(['name', 'title', 'date', 'qr', 'signature', 'signer', 'logo', 'id'], array_column($a['elements'], 'kind'));
        if ($missing) {
            Portal::error('Restore required elements — '.implode(', ', $missing));
        }
        foreach ($a['elements'] as &$e) {
            $e['text'] ??= '';
            if ($e['x'] + $e['w'] > $a['width'] + .01 || $e['y'] + $e['h'] > $a['height'] + .01) {
                Portal::error('Move all elements inside the page.');
            }
            if (! in_array($e['kind'], ['logo', 'signature', 'qr', 'border', 'block']) && $e['size'] < 5) {
                Portal::error('Text must be 5 pt or larger.');
            }
            if ($e['kind'] === 'qr' && min($e['w'], $e['h']) < 25) {
                Portal::error('Allow at least 25 mm on each side of the QR.');
            }
        }

        return $a;
    }

    public function save(Request $request, int $id)
    {
        $t = Portal::layout($id);
        $request->validate([
            'layers' => 'required|json|max:150000',
            'background' => 'nullable|file|mimes:jpg,jpeg,png|max:3906',
        ]);
        $item = self::validateDesign(['elements' => json_decode($request->layers, true)] + $request->only('name', 'paper', 'width', 'height'), $id);
        $item['background'] = $request->file('background') ? Portal::image($request->file('background')) : ($request->boolean('clear') ? null : $t['background']);
        $elements = $item['elements'];
        unset($item['elements']);
        DB::transaction(function () use ($id, $item, $elements) {
            DB::table('certificate_templates')->where('id', $id)->update($item + ['updated_at' => now()]);
            Portal::elements($id, $elements);
            Portal::audit('Template updated', 'Template '.$id);
        });

        return redirect('/admin/templates/'.$id)->with('ok', 'Template saved.');
    }

    public function copy(int $id)
    {
        $item = Portal::layout($id);
        $elements = $item['elements'];
        unset($item['id'],$item['elements']);
        $item['name'] = mb_substr($item['name'], 0, 86).' copy '.bin2hex(random_bytes(3));
        $new = DB::transaction(function () use ($item, $elements) {
            $id = DB::table('certificate_templates')->insertGetId($item);
            Portal::elements($id, $elements);
            Portal::audit('Template copied', 'Template '.$id);

            return $id;
        });

        return redirect('/admin/templates/'.$new);
    }

    public function proof(int $id, string $format)
    {
        $d = [
            'title' => 'Certificate of completion',
            'name' => 'Recipient name',
            'description' => 'Certificate description',
            'signer' => 'Authorized signatory',
            'signature_title' => 'Designation',
            'designation' => 'Internship title',
            'number' => 'Credential ID',
            'logo' => Portal::settings()['logo'],
        ];
        $bytes = (new Renderer())->render($d, Portal::layout($id), $format === 'pdf' ? 'pdf' : 'png', null, $format === 'thumbnail');

        return response($bytes, 200, ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'image/png']);
    }
}
