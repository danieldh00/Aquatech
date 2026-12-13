<script setup lang="ts">
import { onMounted } from 'vue'
import { RouterLink } from 'vue-router'

import { openTasks, refreshTasks, taskTotal } from '@/api/tasks'

import './dashboard.css'

/* Block "Openstaande taken" of the dashboard, like the old app: per task the count, a link and the oldest five. */
onMounted(() => void refreshTasks())
</script>

<template>
  <section
    v-if="openTasks.tasks.length > 0"
    class="tasks"
  >
    <h2>Openstaande taken <span class="tasks-count">{{ taskTotal(openTasks.tasks) }}</span></h2>
    <div class="tasks-grid">
      <section
        v-for="task in openTasks.tasks"
        :key="task.key"
        class="task"
      >
        <RouterLink
          class="task-head"
          :to="task.route"
        >
          <span class="task-title">{{ task.title }}</span><span class="task-badge">{{ task.count }}</span>
        </RouterLink>
        <ul
          v-if="task.items.length > 0"
          class="task-items"
        >
          <li
            v-for="item in task.items"
            :key="item.route"
          >
            <RouterLink :to="item.route">
              <span class="task-label">{{ item.label }}</span><span class="task-meta">{{ item.meta }}</span>
            </RouterLink>
          </li>
        </ul>
        <p
          v-if="task.count > task.items.length && task.items.length > 0"
          class="task-more"
        >
          <RouterLink :to="task.route">
            Alle {{ task.count }} bekijken →
          </RouterLink>
        </p>
      </section>
    </div>
  </section>
</template>
