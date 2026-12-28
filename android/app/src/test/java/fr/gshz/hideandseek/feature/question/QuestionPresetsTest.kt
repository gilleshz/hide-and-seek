package fr.gshz.hideandseek.feature.question

import fr.gshz.hideandseek.domain.model.Edition
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.CustomRule
import org.junit.jupiter.api.Assertions.assertEquals
import org.junit.jupiter.api.Test

class QuestionPresetsTest {

    private val official = emptySet<CustomRule>()
    private val compact = setOf(CustomRule.CompactThermometer)
    private val expert = setOf(CustomRule.ExpertDistances, CustomRule.CompactThermometer)

    private fun distances(edition: Edition, size: GameSize, rules: Set<CustomRule>): List<Double> =
        QuestionPresets.thermometerPresets(edition, size, rules).map { it.meters }

    @Test
    fun `official metric keeps the 5 km rung at every size`() {
        assertEquals(
            listOf(1000.0, 5000.0),
            distances(Edition.Metric, GameSize.Small, official),
        )
        assertEquals(
            listOf(1000.0, 5000.0, 15000.0),
            distances(Edition.Metric, GameSize.Medium, official),
        )
        assertEquals(
            listOf(1000.0, 5000.0, 15000.0, 75000.0),
            distances(Edition.Metric, GameSize.Large, official),
        )
    }

    @Test
    fun `official imperial keeps the 3 mi rung at every size`() {
        assertEquals(
            listOf(804.672, 4828.032),
            distances(Edition.Imperial, GameSize.Small, official),
        )
        assertEquals(
            listOf(804.672, 4828.032, 16093.44),
            distances(Edition.Imperial, GameSize.Medium, official),
        )
        assertEquals(
            listOf(804.672, 4828.032, 16093.44, 80467.2),
            distances(Edition.Imperial, GameSize.Large, official),
        )
    }

    @Test
    fun `compact metric replaces the 5 km rung with 2 km at every size`() {
        assertEquals(
            listOf(1000.0, 2000.0),
            distances(Edition.Metric, GameSize.Small, compact),
        )
        assertEquals(
            listOf(1000.0, 2000.0, 15000.0),
            distances(Edition.Metric, GameSize.Medium, compact),
        )
        assertEquals(
            listOf(1000.0, 2000.0, 15000.0, 75000.0),
            distances(Edition.Metric, GameSize.Large, compact),
        )
    }

    @Test
    fun `compact imperial replaces the 3 mi rung with 1 mi at every size`() {
        assertEquals(
            listOf(804.672, 1609.344),
            distances(Edition.Imperial, GameSize.Small, compact),
        )
        assertEquals(
            listOf(804.672, 1609.344, 16093.44),
            distances(Edition.Imperial, GameSize.Medium, compact),
        )
        assertEquals(
            listOf(804.672, 1609.344, 16093.44, 80467.2),
            distances(Edition.Imperial, GameSize.Large, compact),
        )
    }

    @Test
    fun `expert thermometer has two rungs per size and overrides compact`() {
        assertEquals(listOf(3000.0, 10000.0), distances(Edition.Metric, GameSize.Small, expert))
        assertEquals(listOf(10000.0, 15000.0), distances(Edition.Metric, GameSize.Medium, expert))
        assertEquals(listOf(40000.0, 80000.0), distances(Edition.Metric, GameSize.Large, expert))
        assertEquals(listOf(3218.688, 8046.72), distances(Edition.Imperial, GameSize.Small, expert))
        assertEquals(listOf(8046.72, 16093.44), distances(Edition.Imperial, GameSize.Medium, expert))
        assertEquals(listOf(40233.6, 80467.2), distances(Edition.Imperial, GameSize.Large, expert))
    }

    @Test
    fun `expert radar follows the size table without a custom radius`() {
        fun radar(edition: Edition, size: GameSize) =
            QuestionPresets.radarPresets(edition, size, expert).map { it.meters }

        assertEquals(listOf(500.0, 1000.0, 2000.0, 5000.0, 10000.0), radar(Edition.Metric, GameSize.Small))
        assertEquals(radar(Edition.Metric, GameSize.Small), radar(Edition.Metric, GameSize.Medium))
        assertEquals(listOf(500.0, 10000.0, 15000.0, 40000.0, 80000.0), radar(Edition.Metric, GameSize.Large))
        assertEquals(
            listOf(402.336, 8046.72, 16093.44, 40233.6, 80467.2),
            radar(Edition.Imperial, GameSize.Large),
        )
    }

    @Test
    fun `unknown wire values are dropped`() {
        assertEquals(emptySet<CustomRule>(), CustomRule.fromWireValues(null))
        assertEquals(compact, CustomRule.fromWireValues(listOf("some-newer-rule", "compact_thermometer")))
    }
}
