<?php

namespace App\Http\Controllers;

use App\Models\Event;
use Illuminate\Http\Request;
use App\Http\Requests\EventStoreRequest;
use App\Http\Requests\EventUpdateRequest;
use Illuminate\Support\Facades\DB;

class EventController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        // public route — resolve sanctum user manually; admins also see soft-deleted
        $isAdmin = auth('sanctum')->user()?->role === 'admin';
        $search = addcslashes((string) $request->input('search', ''), '\\%_');

        $events = Event::with('products')
            ->when($isAdmin, fn ($q) => $q->withTrashed())
            ->latest()
            ->when($request->filled('search'), fn ($q) => $q->where('name', 'like', '%'.$search.'%'))
            ->paginate(max(1, min($request->integer('per_page', 15) ?: 15, 100)));

        return response()->json([
            'data' => $events,
            'message' => 'Events retrieved successfully',
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(EventStoreRequest $request)
    {
        try {
            $event = DB::transaction(function () use ($request) {
                $data = $request->validated();
                $items = $data['event_items'];
                unset($data['event_items']);

                $event = Event::create($data);
                $event->syncItems($items);

                return $event->load('products');
            });

            return response()->json([
                'data' => $event,
                'message' => 'Event created successfully',
            ], 201);

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to create event.',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($event)
    {
        // admins can inspect soft-deleted events from the index; guests get 404
        $isAdmin = auth('sanctum')->user()?->role === 'admin';
        $model = $isAdmin
            ? Event::withTrashed()->findOrFail($event)
            : Event::findOrFail($event);

        return response()->json([
            'data' => $model->load('products'),
            'message' => 'Event retrieved successfully',
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Event $event)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(EventUpdateRequest $request, Event $event)
    {
        try {
            $updatedEvent = DB::transaction(function () use ($request, $event) {
                $data = $request->validated();
                $items = $data['event_items'];
                unset($data['event_items']);

                $event->update($data);
                $event->syncItems($items);

                return $event->refresh()->load('products');
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to update event.',
            ], 500);
        }

        return response()->json([
            'data' => $updatedEvent,
            'message' => 'Event updated successfully',
        ], 200);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Event $event)
    {
        try {
            DB::transaction(function () use ($event) {
                $event->delete();
            });

        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to delete event.',
            ], 500);
        }

        return response()->json([
            'message' => 'Event deleted successfully',
        ], 200);
    }

    /**
     * Restore a soft-deleted event.
     */
    public function restore($id)
    {
        $event = Event::withTrashed()->findOrFail($id);

        if (!$event->trashed()) {
            return response()->json([
                'message' => 'Event is not deleted.',
            ], 422);
        }

        try {
            DB::transaction(function () use ($event) {
                $event->restore();
            });
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Failed to restore event.',
            ], 500);
        }

        return response()->json([
            'data' => $event->refresh(),
            'message' => 'Event restored successfully',
        ], 200);
    }
}
