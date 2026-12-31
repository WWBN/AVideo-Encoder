-- Optional NVIDIA GPU (NVENC) encoder for HLS videos, off by default.
ALTER TABLE `configurations_encoder` ADD COLUMN `gpuEncoder` TINYINT(1) NOT NULL DEFAULT 0;

UPDATE configurations_encoder SET  version = '8.4', modified = now() WHERE id = 1;
