<template>
    <div v-if="dependenciesSatisfied">
        <div v-for="childField in field.fields">
            <component
                :is="'detail-' + childField.component"
                :resource-id="resourceId"
                :resource-name="resourceName"
                :field="childField"
                :ref="'field-' + childField.attribute"
            />
        </div>
    </div>
</template>

<script>
import {isSatisfiedOnDetail} from "../dependencies";

export default {
    props: ['resource', 'resourceName', 'resourceId', 'field'],

    created() {
        this.updateDependencyStatus()
    },

    data() {
        return {
            dependenciesSatisfied: false,
        }
    },

    methods: {

        updateDependencyStatus() {
            this.dependenciesSatisfied = isSatisfiedOnDetail(this.field.dependencies);
        },

    }
}
</script>
