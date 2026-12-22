<?php

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Models\Faq;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FaqController extends Controller
{
    public function view(Request $request){
        $faqs = Faq::all();
        return view('faq.view', compact('faqs'));
    }

    public function listFaqs(Request $request){
        if(!Auth::check() || !Auth::user()->mensa_admin){
            return redirect('home');
        }
        $faqs = Faq::all();
        return view('faq.list', compact('faqs'));
    }

    public function edit(Request $request, $id = null){
        if(!Auth::check() || !Auth::user()->mensa_admin){
            return redirect('home');
        }

        try {
            if($id == null){
                $faq = new Faq();
            } else {
                $faq = Faq::findOrFail($id);
            }
        } catch(ModelNotFoundException $e){
            return redirect('home');
        }

        if($request->isMethod('GET')){
            return view('faq.edit', compact('faq'));
        }


        $request->validate([
            'question' => 'required|max:191',
            'answer' => 'required',
        ]);

        $before = $faq->exists ? ['question' => $faq->question, 'answer' => $faq->answer] : [];
        $faq->question = $request->get('question');
        $faq->answer = $request->get('answer');
        $faq->lastEditedBy()->associate(Auth::user());
        $faq->save();
        Audit::record($before === [] ? 'faq.created' : 'faq.updated', $faq, $before, ['question' => $faq->question, 'answer' => $faq->answer]);

        return redirect(route('faq.list'))->with('info', 'FAQ toegevoegd/aangepast!');
    }

    public function delete(Request $request, $id){
        if(!Auth::check() || !Auth::user()->mensa_admin){
            return redirect('home');
        }

        try {
            $faq = Faq::findOrFail($id);
        } catch(ModelNotFoundException $e){
            return redirect('home');
        }

        if($request->isMethod('GET')){
            return view('faq.confirmdelete', compact('faq'));
        }

        Audit::record('faq.deleted', $faq, ['question' => $faq->question, 'answer' => $faq->answer], []);
        $faq->delete();

        return redirect(route('faq.list'))->with('info', 'FAQ verwijderd!');
    }
}
