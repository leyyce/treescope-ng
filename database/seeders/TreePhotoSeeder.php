<?php

namespace Database\Seeders;

use App\Models\TreeMeasurement;
use App\Models\TreePhoto;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TreePhotoSeeder extends Seeder
{
    /**
     * Attach 2-3 unique example photos to every seeded measurement so each measurement
     * satisfies Winnow's Stage 1 photo constraints (min 2 photos, unique paths per submission).
     */
    public function run(): void
    {
        $examplePaths = [
            'tree-photos/examples/Tree1.jpg',
            'tree-photos/examples/Tree2.jpg',
            'tree-photos/examples/Tree3.jpg',
            'tree-photos/examples/Tree4.jpg',
            'tree-photos/examples/Tree5.jpg',
            'tree-photos/examples/Tree6.jpg',
            'tree-photos/examples/Tree7.jpg',
            'tree-photos/examples/Tree8.jpg',
            'tree-photos/examples/Tree9.jpg',
            'tree-photos/examples/Tree10.jpg',
        ];

        $photoNotes = [
            'Full tree silhouette from measurement point',
            'Trunk close-up at breast height (DBH)',
            'Crown and branching angle view',
        ];

        $pathCount = count($examplePaths);
        $measurements = TreeMeasurement::withCount('treePhotos')
            ->orderBy('created_at', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $now = now()->toDateTimeString();
        $rows = [];

        foreach ($measurements as $index => $measurement) {
            if ($measurement->tree_photos_count >= 2) {
                continue;
            }

            $photosToCreate = ($index % 3 === 0) ? 3 : 2;
            $startOffset = ($index * 2) % $pathCount;

            for ($i = 0; $i < $photosToCreate; $i++) {
                $path = $examplePaths[($startOffset + $i) % $pathCount];

                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'tree_measurement_id' => $measurement->id,
                    'user_id' => $measurement->user_id,
                    'path' => $path,
                    'note' => $i === 0 ? $photoNotes[0] : ($i === 1 ? $photoNotes[1] : $photoNotes[2]),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            TreePhoto::insert($chunk);
        }
    }
}
