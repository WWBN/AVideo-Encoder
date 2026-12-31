<?php

require_once __DIR__ . '/VideoTier.php';

class MP4Processor
{
    
    public static function createMP4MaxResolutionFromQueueId($pathFileName, $encoder_queue_id, $maxResolution = 1080){
        _error_log("MP4Processor::createMP4MaxResolutionFromQueueId [$pathFileName, $encoder_queue_id, $maxResolution ] ");
            
        $inputResolution = self::getResolution($pathFileName);
        if($inputResolution> $maxResolution){
            $inputResolution = $maxResolution;
        }
        // Get allowed resolutions from Format::ENCODING_SETTINGS
        $allowedResolutions = array_keys(Format::ENCODING_SETTINGS);
        // Determine the target resolution
        $targetResolution = self::getClosestResolution($inputResolution, $allowedResolutions);

        $destinationFile = Encoder::getTmpFileName($encoder_queue_id, 'mp4', $targetResolution);
        _error_log("MP4Processor::createMP4MaxResolutionFromQueueId [$pathFileName, $encoder_queue_id, $maxResolution ] [{$inputResolution}p] => [{$targetResolution}p] $destinationFile");
        return self::createMP4($pathFileName, $destinationFile, $encoder_queue_id, $targetResolution);
    }

    public static function createMP4MaxResolution($pathFileName, $destinationFile, $maxResolution = 1080){
        
        $inputResolution = self::getResolution($pathFileName);
        if($inputResolution> $maxResolution){
            $inputResolution = $maxResolution;
        }
        return self::createMP4($pathFileName, $destinationFile, 0, $inputResolution);
    }

    public static function createMP4($pathFileName, $destinationFile, $encoder_queue_id = 0, $inputResolution = null)
    {
        _error_log("MP4Processor::createMP4 [$pathFileName, $destinationFile, $encoder_queue_id, $inputResolution ] ");
        global $global;
        // Get allowed resolutions from Format::ENCODING_SETTINGS
        $allowedResolutions = array_keys(Format::ENCODING_SETTINGS);

        // Get the resolution of the input file
        if ($inputResolution === null) {
            $inputResolution = self::getResolution($pathFileName);
        }

        // Determine the target resolution
        $targetResolution = self::getClosestResolution($inputResolution, $allowedResolutions);

        if ($targetResolution === null) {
            throw new Exception("No valid resolution found for the input file.");
        }

        // Load encoding settings for the target resolution
        $encodingSettings = Format::ENCODING_SETTINGS[$targetResolution];

        // Create the FFmpeg command
        $command = self::generateFFmpegCommand(
            $pathFileName,
            $destinationFile,
            $targetResolution,
            $encodingSettings
        );

        if(!empty($encoder_queue_id)){
            $progressFile = "{$global['systemRootPath']}videos/{$encoder_queue_id}_tmpFile_progress.txt";
            $command = "{$command} 1> $progressFile 2>&1";
        } else {
            $command .= ' 2>&1';
        }

        // Execute the FFmpeg command
        _error_log("MP4Processor: Executing FFmpeg command: $command");
        exec($command, $output, $resultCode);

        if ($resultCode !== 0) {
            $message = !empty($progressFile) ? Format::getFFmpegFailureMessage($progressFile, $resultCode)
                : 'FFmpeg failed (exit ' . $resultCode . '): ' . Format::summarizeFFmpegError(implode("\n", $output), $resultCode);
            _error_log('MP4Processor: ' . $message);
            return (object) ['error' => true, 'msg' => $message, 'exit_code' => $resultCode,
                'error_stage' => 'encoding', 'code' => $command];
        }

        _error_log("MP4Processor: MP4 file created successfully at $destinationFile");
        return (object) ['error' => false, 'code' => $command, 'destinationFile' => $destinationFile, 'exit_code' => 0];
    }

    private static function getResolution($pathFileName)
    {
        return VideoTier::getTierHeight($pathFileName);
    }

    private static function getClosestResolution($inputResolution, $allowedResolutions)
    {
        // Sort resolutions in descending order
        rsort($allowedResolutions);

        foreach ($allowedResolutions as $resolution) {
            if ($inputResolution >= $resolution) {
                return $resolution;
            }
        }

        // Return the lowest resolution if no match found
        return $allowedResolutions[count($allowedResolutions) - 1] ?? null;
    }

    private static function generateFFmpegCommand($inputFile, $outputFile, $resolution, $encodingSettings)
    {
        $outputHeight = VideoTier::getOutputHeight($inputFile, $resolution);
        $input = VideoTier::ffmpegInputArgument($inputFile);
        $ffmpeg = get_ffmpeg() . " -i $input " .
            '-preset veryfast '.
            "-vf scale=-2:$outputHeight " .
            "-b:v {$encodingSettings['maxrate']}k " .
            "-minrate {$encodingSettings['minrate']}k " .
            "-maxrate {$encodingSettings['maxrate']}k " .
            "-bufsize {$encodingSettings['bufsize']}k " .
            "-c:v h264 -pix_fmt yuv420p " .
            "-c:a aac -b:a {$encodingSettings['audioBitrate']}k " .
            "-movflags +faststart " .
            "$outputFile";
            
        return removeUserAgentIfNotURL($ffmpeg);
    }
}
