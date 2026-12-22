<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\QuizListRequest;
use App\Http\Resources\QuizResource;
use App\Services\QuizListReader;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuizCatalogController extends Controller
{
    public function index(QuizListRequest $request, QuizListReader $reader): AnonymousResourceCollection
    {
        return QuizResource::collection(
            $reader->paginatePublished($request->validated(), $request->user('sanctum')?->id)->withQueryString()
        );
    }
}
