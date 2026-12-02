<?php

namespace App\Console\Commands;

use Aws\S3\S3Client;
use Aws\S3\Exception\S3Exception;
use Illuminate\Console\Command;

class SetupS3 extends Command
{
    protected $signature = 's3:setup';

    protected $description = 'Create the private S3 bucket and configure browser upload CORS';

    public function handle(): int
    {
        $bucket = (string) config('filesystems.disks.s3.bucket');

        if ($bucket === '') {
            $this->error('AWS_BUCKET is not configured.');
            return self::FAILURE;
        }

        $client = new S3Client([
            'version' => 'latest',
            'region' => (string) config('filesystems.disks.s3.region'),
            'endpoint' => config('filesystems.disks.s3.endpoint'),
            'use_path_style_endpoint' => (bool) config('filesystems.disks.s3.use_path_style_endpoint'),
            'credentials' => [
                'key' => (string) config('filesystems.disks.s3.key'),
                'secret' => (string) config('filesystems.disks.s3.secret'),
            ],
        ]);

        if (! $client->doesBucketExist($bucket)) {
            $client->createBucket(['Bucket' => $bucket]);
        }

        $origins = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('FRONTEND_ORIGINS', 'http://localhost:5173'))
        )));

        try {
            $client->putBucketCors([
                'Bucket' => $bucket,
                'CORSConfiguration' => [
                    'CORSRules' => [
                        [
                            'AllowedOrigins' => $origins,
                            'AllowedMethods' => ['GET', 'PUT', 'HEAD'],
                            'AllowedHeaders' => ['*'],
                            'ExposeHeaders' => ['ETag'],
                            'MaxAgeSeconds' => 3600,
                        ],
                    ],
                ],
            ]);
        } catch (S3Exception $exception) {
            $this->warn('This S3-compatible server does not support PutBucketCors; configure CORS on the server.');
        }

        $this->components->info("S3 bucket [{$bucket}] is ready.");
        return self::SUCCESS;
    }
}
