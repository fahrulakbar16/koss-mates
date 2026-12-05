<?php

namespace App\Actions\Room;

use App\Models\BoardingHouse;
use App\Models\Room;

class GetAvailableRoomsGroupedByBoardingHouse
{
    public function execute(array $data)
    {
        return BoardingHouse::query()
            ->whereHas('rooms', function ($query) {
                $query->where('status', Room::STATUS_AVAILABLE);
            })
            ->with(['cluster', 'rooms' => function ($query) {
                $query->where('status', Room::STATUS_AVAILABLE)->orderBy('name');
            }])
            ->when($data['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('address', 'like', "%{$search}%");
                });
            })
            ->when($data['cluster_id'] ?? null, function ($query, $clusterId) {
                $query->where('cluster_id', $clusterId);
            })
            ->when($data['gender'] ?? null, function ($query, $gender) {
                $query->where('gender', $gender);
            })
            ->orderBy('name')
            ->get();
    }
}
