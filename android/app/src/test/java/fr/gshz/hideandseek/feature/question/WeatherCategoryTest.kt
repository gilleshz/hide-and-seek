package fr.gshz.hideandseek.feature.question

import fr.gshz.hideandseek.domain.model.CustomRule
import fr.gshz.hideandseek.domain.model.GameSize
import fr.gshz.hideandseek.domain.model.QuestionCategory
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class WeatherCategoryTest {

    @Test
    fun weatherIsOfferedOnlyUnderItsRule() {
        assertFalse(QuestionCategory.Weather in availableCategories(GameSize.Large, emptySet()))
        assertTrue(
            QuestionCategory.Weather in
                availableCategories(GameSize.Large, setOf(CustomRule.WeatherQuestions)),
        )
    }
}
