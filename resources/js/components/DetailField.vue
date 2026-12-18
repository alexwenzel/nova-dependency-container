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

        // shown only when every dependency is satisfied (AND, like the form and the validation)
        updateDependencyStatus() {
            const dependencies = this.field.dependencies;

            this.dependenciesSatisfied = dependencies.length > 0
                && dependencies.every(dependency => dependency.satisfied);
        },

    }
}
</script>
