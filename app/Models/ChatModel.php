<?php
declare(strict_types=1);

namespace App\Models;

use App\Core\Database;

final class ChatModel
{
    public static function allConversations(?string $filter = null): array
    {
        if ($filter === 'unassigned') {
            return Database::fetchAll(
                "SELECT * FROM chat_conversations
                 WHERE status = 'open' AND assigned_staff_id IS NULL
                 ORDER BY COALESCE(last_message_at, created_at) DESC, id DESC"
            );
        }
        return Database::fetchAll('SELECT * FROM chat_conversations ORDER BY COALESCE(last_message_at, created_at) DESC, id DESC');
    }

    public static function countAll(): int
    {
        return (int) Database::fetchValue('SELECT COUNT(*) FROM chat_conversations');
    }

    public static function countOpenUnassigned(): int
    {
        return (int) Database::fetchValue(
            "SELECT COUNT(*) FROM chat_conversations WHERE status = 'open' AND assigned_staff_id IS NULL"
        );
    }

    public static function findConversation(int $id, bool $forUpdate = false): ?array
    {
        $lock = $forUpdate ? ' FOR UPDATE' : '';
        return Database::fetchOne("SELECT * FROM chat_conversations WHERE id = ?{$lock}", [$id]);
    }

    public static function findLatestForOwner(?int $customerId, string $guestToken, bool $onlyOpen = false): ?array
    {
        $statusCond = $onlyOpen ? " AND status = 'open'" : '';
        if ($customerId !== null) {
            return Database::fetchOne(
                "SELECT * FROM chat_conversations WHERE customer_id = ?{$statusCond}
                 ORDER BY (status = 'open') DESC, id DESC LIMIT 1",
                [$customerId]
            );
        }
        return Database::fetchOne(
            "SELECT * FROM chat_conversations WHERE guest_token = ?{$statusCond}
             ORDER BY (status = 'open') DESC, id DESC LIMIT 1",
            [$guestToken]
        );
    }

    public static function createConversation(?int $customerId, string $guestToken): int
    {
        Database::execute(
            "INSERT INTO chat_conversations (customer_id, guest_token, guest_name, guest_phone, assigned_staff_id, status, last_message_at)
             VALUES (?, ?, ?, NULL, NULL, 'open', NOW())",
            [$customerId, $customerId ? null : $guestToken, $customerId ? null : 'Khách vãng lai']
        );
        return Database::lastInsertId();
    }

    public static function addMessage(int $conversationId, ?int $senderId, string $senderType, string $message): int
    {
        Database::execute(
            'INSERT INTO chat_messages (conversation_id, sender_id, sender_type, message, is_read) VALUES (?, ?, ?, ?, 0)',
            [$conversationId, $senderId, $senderType, $message]
        );
        $msgId = Database::lastInsertId();
        Database::execute('UPDATE chat_conversations SET last_message_at = NOW() WHERE id = ?', [$conversationId]);
        return $msgId;
    }

    public static function messages(int $conversationId): array
    {
        return Database::fetchAll(
            'SELECT * FROM chat_messages WHERE conversation_id = ? ORDER BY id ASC',
            [$conversationId]
        );
    }

    public static function assignAtomic(int $conversationId, int $staffId): bool
    {
        return Database::execute(
            "UPDATE chat_conversations SET assigned_staff_id = ?
             WHERE id = ? AND status = 'open' AND assigned_staff_id IS NULL",
            [$staffId, $conversationId]
        ) === 1;
    }

    public static function closeConversation(int $conversationId): void
    {
        Database::execute("UPDATE chat_conversations SET status = 'closed' WHERE id = ?", [$conversationId]);
    }

    public static function attachGuestToCustomer(string $guestToken, int $customerId): void
    {
        $guestRows = Database::fetchAll(
            "SELECT id FROM chat_conversations WHERE guest_token = ? AND status = 'open' FOR UPDATE",
            [$guestToken]
        );
        if (!$guestRows) {
            return;
        }
        $existingOpen = Database::fetchOne(
            "SELECT id FROM chat_conversations WHERE customer_id = ? AND status = 'open' LIMIT 1 FOR UPDATE",
            [$customerId]
        );
        foreach ($guestRows as $row) {
            $gid = (int) $row['id'];
            if ($existingOpen) {
                // Merge guest messages into customer's existing open conversation and close guest thread
                Database::execute(
                    'UPDATE chat_messages SET conversation_id = ?, sender_id = COALESCE(sender_id, ?) WHERE conversation_id = ?',
                    [(int) $existingOpen['id'], $customerId, $gid]
                );
                Database::execute(
                    "UPDATE chat_conversations SET customer_id = ?, guest_token = NULL, status = 'closed' WHERE id = ?",
                    [$customerId, $gid]
                );
                Database::execute('UPDATE chat_conversations SET last_message_at = NOW() WHERE id = ?', [(int) $existingOpen['id']]);
            } else {
                Database::execute(
                    'UPDATE chat_conversations SET customer_id = ?, guest_token = NULL, guest_name = NULL WHERE id = ?',
                    [$customerId, $gid]
                );
                Database::execute(
                    "UPDATE chat_messages SET sender_id = ? WHERE conversation_id = ? AND sender_type = 'customer' AND sender_id IS NULL",
                    [$customerId, $gid]
                );
                $existingOpen = ['id' => $gid];
            }
        }
    }
}
