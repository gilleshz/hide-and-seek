package fr.gshz.hideandseek.feature.question

import fr.gshz.hideandseek.domain.model.AskedQuestion
import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.QuestionCategory
import fr.gshz.hideandseek.domain.model.ThermometerResult
import org.junit.jupiter.api.Assertions.assertFalse
import org.junit.jupiter.api.Assertions.assertTrue
import org.junit.jupiter.api.Test

class DoubleRewardTest {

    private val rules = setOf(CustomRule.ExpertNoReward)

    private fun question(category: QuestionCategory) = AskedQuestion(
        uuid = "q",
        roundUuid = "r",
        category = category,
        askedAt = "2026-01-01T00:00:00+00:00",
        revealDeadlineAt = null,
        revealedAt = "2026-01-01T00:01:00+00:00",
        radarAnswer = null,
        thermometerResult = null,
    )

    @Test
    fun `no and colder are doubled`() {
        assertTrue(question(QuestionCategory.Radar).copy(radarAnswer = false).earnsDoubleReward(rules))
        assertTrue(question(QuestionCategory.Matching).copy(matchingAnswer = false).earnsDoubleReward(rules))
        assertTrue(
            question(QuestionCategory.Thermometer)
                .copy(thermometerResult = ThermometerResult.Colder)
                .earnsDoubleReward(rules),
        )
    }

    @Test
    fun `yes, no answer and games without the rule are not doubled`() {
        assertFalse(question(QuestionCategory.Radar).copy(radarAnswer = true).earnsDoubleReward(rules))
        assertFalse(question(QuestionCategory.Matching).earnsDoubleReward(rules))
        assertFalse(question(QuestionCategory.Radar).copy(radarAnswer = false).earnsDoubleReward(emptySet()))
    }
}
