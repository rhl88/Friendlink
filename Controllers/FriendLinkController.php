<?php

namespace App\Apps\Friendlink\Controllers;

use App\Apps\Friendlink\Services\FriendLinkService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class FriendLinkController extends Controller
{
    protected FriendLinkService $service;

    public function __construct(FriendLinkService $service)
    {
        $this->service = $service;
    }

    public function linkIndex()
    {
        return view('friendlink::links.index');
    }

    public function linkList(Request $request)
    {
        $result = $this->service->getLinks($request->all());

        return response()->json($result);
    }

    public function linkShow($id)
    {
        $result = $this->service->getLink($id);

        return response()->json($result);
    }

    public function linkStore(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:100',
            'url' => 'required|url|max:500',
            'group_id' => 'nullable|integer',
            'logo' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
        ]);

        $result = $this->service->storeLink($request->all());

        return response()->json($result);
    }

    public function linkUpdate(Request $request, $id)
    {
        $result = $this->service->updateLink($id, $request->all());

        return response()->json($result);
    }

    public function linkDestroy($id)
    {
        $result = $this->service->destroyLink($id);

        return response()->json($result);
    }

    public function linkBatchDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $result = $this->service->batchDestroyLinks($request->input('ids'));

        return response()->json($result);
    }

    public function linkReview(Request $request, $id)
    {
        $request->validate([
            'action' => 'required|in:approve,reject',
            'apply_note' => 'nullable|string|max:255',
        ]);

        $result = $this->service->reviewLink($id, $request->all());

        return response()->json($result);
    }

    public function linkClick($id)
    {
        $result = $this->service->incrementClicks($id);

        return response()->json($result);
    }

    public function linkApply(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:100',
            'url' => 'required|url|max:500',
            'group_id' => 'nullable|integer',
            'logo' => 'nullable|string|max:500',
            'description' => 'nullable|string|max:255',
            'contact_email' => 'nullable|email|max:100',
        ]);

        $result = $this->service->applyLink($request->all());

        return response()->json($result);
    }

    public function groupIndex()
    {
        return view('friendlink::groups.index');
    }

    public function groupList(Request $request)
    {
        $result = $this->service->getGroups($request->all());

        return response()->json($result);
    }

    public function groupAll()
    {
        $result = $this->service->getAllGroups();

        return response()->json($result);
    }

    public function groupShow($id)
    {
        $result = $this->service->getGroup($id);

        return response()->json($result);
    }

    public function groupStore(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:50',
            'code' => 'required|string|max:50|regex:/^[a-z][a-z0-9_]*$/',
        ]);

        $result = $this->service->storeGroup($request->all());

        return response()->json($result);
    }

    public function groupUpdate(Request $request, $id)
    {
        $result = $this->service->updateGroup($id, $request->all());

        return response()->json($result);
    }

    public function groupDestroy($id)
    {
        $result = $this->service->destroyGroup($id);

        return response()->json($result);
    }
}
