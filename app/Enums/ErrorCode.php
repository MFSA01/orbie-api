<?php

namespace App\Enums;

/**
 * Stable machine-readable codes returned in `error.code`.
 */
enum ErrorCode: string
{
    // Transport and framework errors.
    case InvalidJson = 'INVALID_JSON';
    case StatefulOriginRequired = 'STATEFUL_ORIGIN_REQUIRED';
    case BadRequest = 'BAD_REQUEST';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case PayloadTooLarge = 'PAYLOAD_TOO_LARGE';
    case CsrfTokenMismatch = 'CSRF_TOKEN_MISMATCH';
    case ValidationFailed = 'VALIDATION_FAILED';
    case RateLimited = 'RATE_LIMITED';
    case ServerError = 'SERVER_ERROR';

    // Auth.
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case EmailNotVerified = 'EMAIL_NOT_VERIFIED';
    case VerificationLinkInvalid = 'VERIFICATION_LINK_INVALID';
    case GoogleTokenInvalid = 'GOOGLE_TOKEN_INVALID';
    case GoogleEmailUnverified = 'GOOGLE_EMAIL_UNVERIFIED';
    case GoogleAccountConflict = 'GOOGLE_ACCOUNT_CONFLICT';

    // Cloud save.
    case RevisionConflict = 'REVISION_CONFLICT';
    case RevisionRequired = 'REVISION_REQUIRED';
    case ThumbnailTooLarge = 'THUMBNAIL_TOO_LARGE';
    case ThumbnailInvalid = 'THUMBNAIL_INVALID';

    // Catalog.
    case CatalogUnavailable = 'CATALOG_UNAVAILABLE';

    // Saved-Design v3 rules.
    case LegacySchemaNotSupported = 'LEGACY_SCHEMA_NOT_SUPPORTED';
    case CatalogIdentityMismatch = 'CATALOG_IDENTITY_MISMATCH';
    case DesignSchemaInvalid = 'DESIGN_SCHEMA_INVALID';
    case InstanceLimitExceeded = 'INSTANCE_LIMIT_EXCEEDED';
    case InstanceIdInvalid = 'INSTANCE_ID_INVALID';
    case InstanceIdDuplicate = 'INSTANCE_ID_DUPLICATE';
    case ProductNotFound = 'PRODUCT_NOT_FOUND';
    case ColorNotAllowed = 'COLOR_NOT_ALLOWED';
    case BaseInvalid = 'BASE_INVALID';
    case AnchorOccupied = 'ANCHOR_OCCUPIED';
    case GraphNotATree = 'GRAPH_NOT_A_TREE';
    case InstanceNotFound = 'INSTANCE_NOT_FOUND';
    case AnchorNotFound = 'ANCHOR_NOT_FOUND';
    case PortDirectionInvalid = 'PORT_DIRECTION_INVALID';
    case ConnectionNotAllowed = 'CONNECTION_NOT_ALLOWED';
    case BridgeRequired = 'BRIDGE_REQUIRED';
    case LargeBridgeRequired = 'LARGE_BRIDGE_REQUIRED';
    case ChildNotPermitted = 'CHILD_NOT_PERMITTED';
    case ResinSiblingLimit = 'RESIN_SIBLING_LIMIT';
    case RotationNotAllowed = 'ROTATION_NOT_ALLOWED';
    case DepthLimitExceeded = 'DEPTH_LIMIT_EXCEEDED';

    public function status(): int
    {
        return match ($this) {
            self::InvalidJson, self::StatefulOriginRequired, self::BadRequest => 400,
            self::Unauthenticated, self::InvalidCredentials, self::GoogleTokenInvalid => 401,
            self::Forbidden, self::GoogleEmailUnverified, self::EmailNotVerified => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::RevisionConflict, self::GoogleAccountConflict => 409,
            self::PayloadTooLarge => 413,
            self::CsrfTokenMismatch => 419,
            self::RevisionRequired => 428,
            self::RateLimited => 429,
            self::ServerError => 500,
            self::CatalogUnavailable => 503,
            default => 422,
        };
    }

    public function message(): string
    {
        return match ($this) {
            self::InvalidJson => 'Body permintaan bukan JSON yang valid.',
            self::StatefulOriginRequired => 'Login hanya bisa dilakukan dari aplikasi web yang terdaftar.',
            self::BadRequest => 'Permintaan tidak dapat diproses.',
            self::Unauthenticated => 'Silakan login terlebih dahulu.',
            self::Forbidden => 'Kamu tidak punya akses ke sumber ini.',
            self::NotFound => 'Data tidak ditemukan.',
            self::MethodNotAllowed => 'Metode HTTP tidak didukung untuk alamat ini.',
            self::PayloadTooLarge => 'Ukuran permintaan terlalu besar.',
            self::CsrfTokenMismatch => 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            self::ValidationFailed => 'Data yang dikirim tidak valid.',
            self::RateLimited => 'Terlalu banyak permintaan. Coba lagi sebentar lagi.',
            self::ServerError => 'Terjadi kesalahan di server.',
            self::InvalidCredentials => 'Email atau password salah.',
            self::EmailNotVerified => 'Email kamu belum diverifikasi. Cek email untuk tautan verifikasi.',
            self::VerificationLinkInvalid => 'Tautan verifikasi tidak valid atau sudah kedaluwarsa.',
            self::GoogleTokenInvalid => 'Login Google gagal diverifikasi.',
            self::GoogleEmailUnverified => 'Email akun Google belum terverifikasi.',
            self::GoogleAccountConflict => 'Email ini sudah tertaut ke akun Google lain.',
            self::RevisionConflict => 'Desain telah diubah di tab atau perangkat lain.',
            self::RevisionRequired => 'revisionToken wajib dikirim di body atau header If-Match.',
            self::ThumbnailTooLarge => 'Thumbnail melebihi 256 KiB.',
            self::ThumbnailInvalid => 'Thumbnail harus berupa gambar PNG atau WebP yang valid.',
            self::CatalogUnavailable => 'Katalog belum tersedia. Coba lagi nanti.',
            self::LegacySchemaNotSupported => 'Desain format v1/v2 tidak didukung.',
            self::CatalogIdentityMismatch => 'Versi desain tidak cocok dengan katalog aktif.',
            self::DesignSchemaInvalid => 'Struktur desain tidak sesuai format v3.',
            self::InstanceLimitExceeded => 'Desain maksimal berisi 32 komponen.',
            self::InstanceIdInvalid => 'ID komponen tidak boleh kosong.',
            self::InstanceIdDuplicate => 'ID komponen harus unik.',
            self::ProductNotFound => 'Produk tidak ada di katalog aktif.',
            self::ColorNotAllowed => 'Warna tidak tersedia untuk produk ini.',
            self::BaseInvalid => 'Desain harus punya tepat satu base yang valid.',
            self::AnchorOccupied => 'Satu titik sambung hanya boleh dipakai sekali.',
            self::GraphNotATree => 'Semua komponen harus tersambung ke base tanpa siklus.',
            self::InstanceNotFound => 'Sambungan merujuk komponen yang tidak ada.',
            self::AnchorNotFound => 'Titik sambung tidak ada pada produk ini.',
            self::PortDirectionInvalid => 'Arah titik sambung tidak valid.',
            self::ConnectionNotAllowed => 'Jenis sambungan ini tidak diizinkan.',
            self::BridgeRequired => 'Charm harus dipasang lewat jump ring pada titik ini.',
            self::LargeBridgeRequired => 'Charm ini memerlukan jump ring 10 mm pada titik ini.',
            self::ChildNotPermitted => 'Jump ring 6 mm tidak bisa dipasang pada base ini.',
            self::ResinSiblingLimit => 'Satu jump ring 10 mm hanya boleh memuat satu charm resin LICHÉRA langsung.',
            self::RotationNotAllowed => 'Hanya charm yang boleh diputar.',
            self::DepthLimitExceeded => 'Kedalaman rangkaian maksimal 12.',
        };
    }

    public static function fromStatus(int $status): self
    {
        return match (true) {
            $status === 401 => self::Unauthenticated,
            $status === 403 => self::Forbidden,
            $status === 404 => self::NotFound,
            $status === 405 => self::MethodNotAllowed,
            $status === 413 => self::PayloadTooLarge,
            $status === 419 => self::CsrfTokenMismatch,
            $status === 422 => self::ValidationFailed,
            $status === 429 => self::RateLimited,
            $status < 500 => self::BadRequest,
            default => self::ServerError,
        };
    }
}
