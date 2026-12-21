<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\CalendarEvent;
use App\Models\Division;
use App\Models\Task;
use App\Models\TaskAssignee;
use App\Models\TaskStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_notification_feed_only_returns_the_users_unread_notifications_for_visible_tasks(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Jakarta');
        $division = $this->createTestDivision($branch, 'Operasional');
        $staff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $otherStaff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $visibleTask = $this->createAssignedTask($staff, $staff, $branch, $division);
        $invisibleTask = $this->createAssignedTask($staff, $otherStaff, $branch, $division);
        $visibleNotification = $this->createNotification($staff, $visibleTask, 'visible-event');
        $this->createNotification($staff, $invisibleTask, 'invisible-event');
        $this->createNotification($otherStaff, $visibleTask, 'other-recipient-event');

        $this->actingAs($staff)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.id', $visibleNotification)
            ->assertJsonPath('notifications.0.task_title', $visibleTask->title)
            ->assertJsonPath('unread_count', 1);
    }

    public function test_notification_feed_returns_only_schedule_reminders_for_visible_events(): void
    {
        $recipient = User::factory()->create(['role' => 'staff']);
        $otherUser = User::factory()->create(['role' => 'staff']);
        $visibleEvent = $this->createPrivateCalendarEvent($recipient, 'Jadwal yang terlihat');
        $invisibleEvent = $this->createPrivateCalendarEvent($otherUser, 'Jadwal privat');
        $notificationId = $this->createScheduleNotification($recipient, $visibleEvent, 'visible-schedule-event');
        $this->createScheduleNotification($recipient, $invisibleEvent, 'invisible-schedule-event');

        $this->actingAs($recipient)
            ->getJson(route('notifications.index'))
            ->assertOk()
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.id', $notificationId)
            ->assertJsonPath('notifications.0.calendar_event_id', $visibleEvent->id)
            ->assertJsonPath('notifications.0.schedule_title', $visibleEvent->title)
            ->assertJsonPath('unread_count', 1);
    }

    public function test_user_can_mark_their_notification_read_but_cannot_mark_another_users_notification(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Bandung');
        $division = $this->createTestDivision($branch, 'Teknik');
        $staff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $otherStaff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $task = $this->createAssignedTask($staff, $staff, $branch, $division);
        $ownNotification = $this->createNotification($staff, $task, 'own-event');
        $otherNotification = $this->createNotification($otherStaff, $task, 'other-event');

        $this->actingAs($staff)
            ->postJson(route('notifications.read', $ownNotification))
            ->assertOk()
            ->assertJsonPath('notification.id', $ownNotification)
            ->assertJsonPath('unread_count', 0);

        $this->assertDatabaseHas('notifications', [
            'id' => $ownNotification,
            'notifiable_id' => $staff->id,
        ]);
        $this->assertNotNull(DB::table('notifications')->where('id', $ownNotification)->value('read_at'));

        $this->postJson(route('notifications.read', $otherNotification))->assertNotFound();
        $this->assertNull(DB::table('notifications')->where('id', $otherNotification)->value('read_at'));
    }

    public function test_mark_all_read_only_updates_notifications_owned_by_the_authenticated_user(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Semarang');
        $division = $this->createTestDivision($branch, 'Layanan');
        $staff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $otherStaff->update(['branch_id' => $branch->id, 'division_id' => $division->id]);
        $task = $this->createAssignedTask($staff, $staff, $branch, $division);
        $ownNotification = $this->createNotification($staff, $task, 'own-unread-event');
        $otherNotification = $this->createNotification($otherStaff, $task, 'other-unread-event');

        $this->actingAs($staff)
            ->postJson(route('notifications.read-all'))
            ->assertOk()
            ->assertJsonPath('unread_count', 0);

        $this->assertNotNull(DB::table('notifications')->where('id', $ownNotification)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id', $otherNotification)->value('read_at'));
    }

    public function test_task_deep_link_data_only_returns_the_task_if_the_user_can_see_it(): void
    {
        $staff = User::factory()->create(['role' => 'staff']);
        $otherStaff = User::factory()->create(['role' => 'staff']);
        $branch = $this->createTestBranch('Surabaya');
        $division = $this->createTestDivision($branch, 'Produksi');
        $visibleTask = $this->createAssignedTask($staff, $staff, $branch, $division);
        $invisibleTask = $this->createAssignedTask($staff, $otherStaff, $branch, $division);

        $this->actingAs($staff)
            ->getJson(route('tasks.data', ['task' => $visibleTask->id]))
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('tasks.0.id', $visibleTask->id);

        $this->getJson(route('tasks.data', ['task' => $invisibleTask->id]))
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonCount(0, 'tasks');
    }

    private function createAssignedTask(User $creator, User $assignee, Branch $branch, Division $division): Task
    {
        $task = Task::query()->create([
            'title' => 'Task '.$assignee->id.'-'.$creator->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'assignee_id' => $assignee->id,
            'created_by' => $creator->id,
            'status' => 'todo',
        ]);

        TaskAssignee::query()->create([
            'task_id' => $task->id,
            'user_id' => $assignee->id,
            'task_status_id' => TaskStatus::query()->where('slug', 'todo')->firstOrFail()->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
        ]);

        return $task;
    }

    private function createNotification(User $recipient, Task $task, string $eventKey): string
    {
        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'task.assigned',
            'notifiable_type' => User::class,
            'notifiable_id' => $recipient->id,
            'task_id' => $task->id,
            'event_key' => $eventKey,
            'data' => json_encode([
                'title' => 'Task diperbarui',
                'description' => 'Ada pembaruan pada task.',
                'task_title' => $task->title,
                'sender' => 'Admin',
                'url' => route('tasks.index', ['task' => $task->id]),
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $notificationId;
    }

    private function createPrivateCalendarEvent(User $owner, string $title): CalendarEvent
    {
        $event = CalendarEvent::query()->create([
            'created_by' => $owner->id,
            'owner_id' => $owner->id,
            'source' => 'manual',
            'event_type' => 'meeting',
            'visibility' => 'private',
            'title' => $title,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Jakarta',
        ]);
        $event->participants()->attach($owner);

        return $event;
    }

    private function createScheduleNotification(User $recipient, CalendarEvent $event, string $eventKey): string
    {
        $notificationId = (string) Str::uuid();
        DB::table('notifications')->insert([
            'id' => $notificationId,
            'type' => 'schedule.reminder',
            'notifiable_type' => User::class,
            'notifiable_id' => $recipient->id,
            'calendar_event_id' => $event->id,
            'task_id' => null,
            'event_key' => $eventKey,
            'data' => json_encode([
                'title' => 'Pengingat jadwal',
                'description' => 'Jadwal segera dimulai.',
                'schedule_title' => $event->title,
                'url' => route('schedule.index'),
            ], JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $notificationId;
    }
}
