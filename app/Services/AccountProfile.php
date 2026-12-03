<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\UserModel;
use DomainException;

final class AccountProfile
{
    public static function updateProfile(int $userId, array $data): void
    {
        $name = is_string($data['full_name'] ?? null) ? trim($data['full_name']) : '';
        $phone = is_string($data['phone'] ?? null) ? trim($data['phone']) : '';
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
            throw new DomainException('Nhập họ tên từ 2 đến 150 ký tự.');
        }
        if (!preg_match('/^0[0-9]{9}$/D', $phone)) {
            throw new DomainException('Số điện thoại gồm 10 chữ số và bắt đầu bằng 0.');
        }
        Database::transaction(static function () use ($userId, $name, $phone, $data): void {
            $user = UserModel::lockOwner($userId);
            if (!$user) {
                throw new DomainException('Không tìm thấy tài khoản hợp lệ.');
            }
            if (isset($data['revision'])) {
                $rev = filter_var($data['revision'], FILTER_VALIDATE_INT);
                if ($rev === false || $user['revision'] !== $rev) {
                    throw new DomainException('Tài khoản đã thay đổi. Hãy tải lại trang.');
                }
            }
            if (UserModel::phoneExistsForOther($phone, $userId)) {
                throw new DomainException('Số điện thoại đã được tài khoản khác sử dụng.');
            }
            UserModel::updateProfile($userId, $name, $phone);
        }, 'READ COMMITTED');
        if (($_SESSION['store_buyer']['id'] ?? null) === $userId) {
            $_SESSION['store_buyer']['full_name'] = $name;
            $_SESSION['store_buyer']['phone'] = $phone;
        }
    }

    /**
     * Lock order: users (owner) -> user_addresses (id ASC).
     * Guarantees ownership and exactly 1 default address whenever >= 1 address exists.
     */
    public static function saveAddress(int $userId, array $data, ?int $addressId = null): int
    {
        $clean = self::validateAddress($data);
        $wantDefault = !empty($data['is_default']);
        return Database::transaction(static function () use ($userId, $clean, $addressId, $wantDefault): int {
            if (!UserModel::lockOwner($userId)) {
                throw new DomainException('Không tìm thấy tài khoản hợp lệ.');
            }
            $owned = UserModel::addressesForUser($userId, true);
            $otherDefaults = [];
            $targetFound = false;
            foreach ($owned as $row) {
                $rid = (int) $row['id'];
                if ($addressId !== null && $rid === $addressId) {
                    $targetFound = true;
                } elseif (!empty($row['is_default'])) {
                    $otherDefaults[] = $rid;
                }
            }
            if ($addressId !== null && !$targetFound) {
                throw new DomainException('Không tìm thấy địa chỉ thuộc tài khoản của bạn.');
            }
            $isDefault = ($wantDefault || !$owned || !$otherDefaults) ? 1 : 0;
            if ($isDefault) {
                UserModel::clearDefaultAddresses($userId);
            } elseif (count($otherDefaults) > 1) {
                UserModel::markAddressDefault($userId, end($otherDefaults));
            }
            if ($addressId !== null) {
                UserModel::updateAddress($userId, $addressId, $clean, $isDefault);
                return $addressId;
            }
            return UserModel::insertAddress($userId, $clean, $isDefault);
        }, 'READ COMMITTED');
    }

    /**
     * Lock order: users (owner) -> user_addresses (id ASC).
     */
    public static function setDefaultAddress(int $userId, int $addressId): void
    {
        Database::transaction(static function () use ($userId, $addressId): void {
            if (!UserModel::lockOwner($userId)) {
                throw new DomainException('Không tìm thấy tài khoản hợp lệ.');
            }
            $owned = UserModel::addressesForUser($userId, true);
            $found = false;
            foreach ($owned as $row) {
                if ((int) $row['id'] === $addressId) {
                    $found = true;
                    break;
                }
            }
            if (!$found) {
                throw new DomainException('Không tìm thấy địa chỉ thuộc tài khoản của bạn.');
            }
            UserModel::markAddressDefault($userId, $addressId);
        }, 'READ COMMITTED');
    }

    /**
     * Lock order: users (owner) -> user_addresses (id ASC).
     */
    public static function deleteAddress(int $userId, int $addressId): void
    {
        Database::transaction(static function () use ($userId, $addressId): void {
            if (!UserModel::lockOwner($userId)) {
                throw new DomainException('Không tìm thấy tài khoản hợp lệ.');
            }
            $owned = UserModel::addressesForUser($userId, true);
            $target = null;
            $remainingDefaults = [];
            $remainingCount = 0;
            foreach ($owned as $row) {
                if ((int) $row['id'] === $addressId) {
                    $target = $row;
                } else {
                    $remainingCount++;
                    if (!empty($row['is_default'])) {
                        $remainingDefaults[] = (int) $row['id'];
                    }
                }
            }
            if (!$target) {
                throw new DomainException('Không tìm thấy địa chỉ thuộc tài khoản của bạn.');
            }
            UserModel::deleteAddress($userId, $addressId);
            if ($remainingCount > 0) {
                if (!$remainingDefaults) {
                    UserModel::promoteLatestAddressToDefault($userId);
                } elseif (count($remainingDefaults) > 1) {
                    UserModel::markAddressDefault($userId, end($remainingDefaults));
                }
            }
        }, 'READ COMMITTED');
    }

    private static function validateAddress(array $data): array
    {
        $clean = [];
        foreach (['receiver_name' => 150, 'receiver_phone' => 20, 'province' => 100, 'district' => 100,
            'ward' => 100, 'street_address' => 255] as $key => $limit) {
            $val = is_string($data[$key] ?? null) ? trim($data[$key]) : '';
            if ($val === '' || mb_strlen($val) > $limit) {
                throw new DomainException('Điền đầy đủ thông tin người nhận và địa chỉ giao hàng.');
            }
            $clean[$key] = $val;
        }
        if (mb_strlen($clean['receiver_name']) < 2) {
            throw new DomainException('Họ tên người nhận cần ít nhất 2 ký tự.');
        }
        if (!preg_match('/^0[0-9]{9}$/D', $clean['receiver_phone'])) {
            throw new DomainException('Số điện thoại nhận hàng gồm 10 chữ số và bắt đầu bằng 0.');
        }
        return $clean;
    }
}
