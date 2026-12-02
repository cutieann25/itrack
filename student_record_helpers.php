<?php

function delete_student_record(mysqli $conn, int $student_id): void
{
    $conn->begin_transaction();

    try {
        $lookup = $conn->prepare('SELECT student_name, device_id FROM students WHERE id = ? FOR UPDATE');
        if (!$lookup) {
            throw new RuntimeException('Unable to prepare student lookup for deletion.');
        }
        $lookup->bind_param('i', $student_id);
        if (!$lookup->execute()) {
            $lookup->close();
            throw new RuntimeException('Unable to load student record for deletion.');
        }
        $student = $lookup->get_result()->fetch_assoc();
        $lookup->close();
        if (!$student) {
            throw new RuntimeException('Student record was not found.');
        }

        $student_id_string = (string)$student_id;
        $student_name = $student['student_name'];
        $device_id = $student['device_id'];

        $tokens = $conn->prepare('DELETE FROM student_api_tokens WHERE student_id = ?');
        if (!$tokens) {
            throw new RuntimeException('Unable to prepare student token deletion.');
        }
        $tokens->bind_param('i', $student_id);
        if (!$tokens->execute()) {
            $tokens->close();
            throw new RuntimeException('Unable to delete student tokens.');
        }
        $tokens->close();

        $attendance = $conn->prepare("DELETE FROM attendance_logs
            WHERE student_id = ? OR student_id = ?
            OR (device_id IS NOT NULL AND device_id <> '' AND device_id = ?)");
        if (!$attendance) {
            throw new RuntimeException('Unable to prepare student attendance deletion.');
        }
        $attendance->bind_param('sss', $student_name, $student_id_string, $device_id);
        if (!$attendance->execute()) {
            $attendance->close();
            throw new RuntimeException('Unable to delete student attendance history.');
        }
        $attendance->close();

        foreach (['performance_evaluations', 'student_supervisor_assignments'] as $table) {
            $related = $conn->prepare("DELETE FROM {$table} WHERE student_id = ? OR student_id = ?");
            if (!$related) {
                throw new RuntimeException('Unable to prepare related student record deletion.');
            }
            $related->bind_param('ss', $student_id_string, $student_name);
            if (!$related->execute()) {
                $related->close();
                throw new RuntimeException('Unable to delete related student records.');
            }
            $related->close();
        }

        $delete = $conn->prepare('DELETE FROM students WHERE id = ?');
        if (!$delete) {
            throw new RuntimeException('Unable to prepare student deletion.');
        }
        $delete->bind_param('i', $student_id);
        if (!$delete->execute() || $delete->affected_rows !== 1) {
            $delete->close();
            throw new RuntimeException('Unable to delete student record.');
        }
        $delete->close();

        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}

function delete_student_record_by_identifier(mysqli $conn, string $identifier): void
{
    $student = null;
    if (ctype_digit($identifier) && (int)$identifier > 0) {
        $lookup = $conn->prepare('SELECT id FROM students WHERE id = ? LIMIT 1');
        if (!$lookup) {
            throw new RuntimeException('Unable to prepare student lookup for deletion.');
        }
        $numeric_id = (int)$identifier;
        $lookup->bind_param('i', $numeric_id);
        if (!$lookup->execute()) {
            $lookup->close();
            throw new RuntimeException('Unable to load student record for deletion.');
        }
        $student = $lookup->get_result()->fetch_assoc();
        $lookup->close();
    }

    if (!$student) {
        $lookup = $conn->prepare('SELECT id FROM students WHERE student_name = ? LIMIT 1');
        if (!$lookup) {
            throw new RuntimeException('Unable to prepare student lookup for deletion.');
        }
        $lookup->bind_param('s', $identifier);
        if (!$lookup->execute()) {
            $lookup->close();
            throw new RuntimeException('Unable to load student record for deletion.');
        }
        $student = $lookup->get_result()->fetch_assoc();
        $lookup->close();
    }

    if ($student) {
        delete_student_record($conn, (int)$student['id']);
        return;
    }

    $conn->begin_transaction();
    try {
        foreach (['attendance_logs', 'performance_evaluations', 'student_supervisor_assignments'] as $table) {
            $related = $conn->prepare("DELETE FROM {$table} WHERE student_id = ?");
            if (!$related) {
                throw new RuntimeException('Unable to prepare related student record deletion.');
            }
            $related->bind_param('s', $identifier);
            if (!$related->execute()) {
                $related->close();
                throw new RuntimeException('Unable to delete related student records.');
            }
            $related->close();
        }
        $conn->commit();
    } catch (Throwable $e) {
        $conn->rollback();
        throw $e;
    }
}
